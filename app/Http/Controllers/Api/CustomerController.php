<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\UdharPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    /**
     * Sales belonging to this customer — either by the new
     * customer_id link, or by the old plain customer_name string.
     */
    private function customerSalesQuery(int $shopId, Customer $customer)
    {
        return Sale::where('shop_id', $shopId)
            ->where(function ($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                    ->orWhere(function ($q2) use ($customer) {
                        $q2->whereNull('customer_id')
                            ->where('customer_name', $customer->name);
                    });
            });
    }

    private function customerBalance(int $shopId, Customer $customer): array
    {
        $sales = $this->customerSalesQuery($shopId, $customer);

        return [
            'udhar_balance' => (float) (clone $sales)->sum('remaining_amount'),
            'total_sales' => (float) (clone $sales)->sum('total_amount'),
            'total_paid' => (float) (clone $sales)->sum('paid_amount'),
        ];
    }

    private function withBalance(int $shopId, Customer $customer): Customer
    {
        $balance = $this->customerBalance($shopId, $customer);
        $customer->udhar_balance = $balance['udhar_balance'];
        $customer->total_sales = $balance['total_sales'];
        $customer->total_paid = $balance['total_paid'];

        return $customer;
    }

    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $customers = Customer::where('shop_id', $shopId)
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($q2) use ($request) {
                    $q2->where('name', 'like', '%' . $request->search . '%')
                        ->orWhere('phone', 'like', '%' . $request->search . '%');
                });
            })
            ->latest()
            ->paginate(20);

        $customers->getCollection()->transform(
            fn (Customer $customer) => $this->withBalance($shopId, $customer)
        );

        return response()->json($customers);
    }

    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('customers')->where('shop_id', $shopId),
            ],
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
        ]);

        $customer = Customer::create(array_merge($validated, [
            'shop_id' => $shopId,
        ]));

        return response()->json($this->withBalance($shopId, $customer), 201);
    }

    public function show(Request $request, Customer $customer)
    {
        $shopId = $request->user()->shop_id;

        if ($customer->shop_id !== $shopId) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        $customer = $this->withBalance($shopId, $customer);
        $customer->sales = $this->customerSalesQuery($shopId, $customer)
            ->with('items.product')
            ->latest()
            ->get();
        $customer->payments = UdharPayment::where('shop_id', $shopId)
            ->where('customer_id', $customer->id)
            ->with('sale:id,invoice_number')
            ->latest()
            ->get();

        return response()->json($customer);
    }

    public function update(Request $request, Customer $customer)
    {
        $shopId = $request->user()->shop_id;

        if ($customer->shop_id !== $shopId) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('customers')->where('shop_id', $shopId)->ignore($customer->id),
            ],
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
        ]);

        $customer->update($validated);

        return response()->json($this->withBalance($shopId, $customer));
    }

    public function destroy(Request $request, Customer $customer)
    {
        $shopId = $request->user()->shop_id;

        if ($customer->shop_id !== $shopId) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        // Sales keep their customer_name string; the customer_id link
        // is cleared by the nullOnDelete foreign key.
        $customer->delete();

        return response()->json(['message' => 'Customer deleted.']);
    }

    /**
     * POST /customers/{customer}/payments
     * Receive an udhar (credit) payment from a customer.
     * If sale_id is given, that sale is paid first and any excess
     * goes to the customer's oldest unpaid sales. Otherwise the
     * payment is applied to the oldest unpaid sales first.
     * A sale's remaining_amount never goes below 0.
     */
    public function receivePayment(Request $request, Customer $customer)
    {
        $shopId = $request->user()->shop_id;

        if ($customer->shop_id !== $shopId) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'sale_id' => 'nullable|exists:sales,id',
            'payment_method' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:500',
        ]);

        $amount = (float) $validated['amount'];

        $totalRemaining = (float) $this->customerSalesQuery($shopId, $customer)
            ->sum('remaining_amount');

        if ($amount > $totalRemaining) {
            return response()->json([
                'message' => 'Amount exceeds total remaining udhar.',
                'total_remaining' => $totalRemaining,
            ], 422);
        }

        $payments = DB::transaction(function () use (
            $shopId,
            $customer,
            $validated,
            $amount
        ) {
            $remainingToApply = $amount;
            $payments = [];

            // Order: the chosen sale first (if any), then oldest unpaid.
            $sales = $this->customerSalesQuery($shopId, $customer)
                ->where('remaining_amount', '>', 0)
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [
                    $validated['sale_id'] ?? 0,
                ])
                ->orderBy('created_at', 'asc')
                ->lockForUpdate()
                ->get();

            // If a sale_id was given, it must belong to this customer.
            if (!empty($validated['sale_id'])) {
                $chosen = $sales->firstWhere('id', (int) $validated['sale_id']);
                if (!$chosen) {
                    abort(422, 'That sale does not belong to this customer or has no remaining balance.');
                }
            }

            foreach ($sales as $sale) {
                if ($remainingToApply <= 0) {
                    break;
                }

                $apply = min($remainingToApply, (float) $sale->remaining_amount);

                $sale->paid_amount = (float) $sale->paid_amount + $apply;
                $sale->remaining_amount = (float) $sale->remaining_amount - $apply;
                $sale->save();

                $payments[] = UdharPayment::create([
                    'shop_id' => $shopId,
                    'customer_id' => $customer->id,
                    'sale_id' => $sale->id,
                    'amount' => $apply,
                    'payment_method' => $validated['payment_method'] ?? 'cash',
                    'note' => $validated['note'] ?? null,
                ]);

                $remainingToApply -= $apply;
            }

            return $payments;
        });

        return response()->json([
            'message' => 'Payment received.',
            'payments' => $payments,
            'customer' => $this->withBalance($shopId, $customer->fresh()),
        ], 201);
    }
}
