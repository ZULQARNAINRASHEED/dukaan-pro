<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleReturnController extends Controller
{
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $returns = SaleReturn::where('shop_id', $shopId)
            ->with([
                'sale:id,invoice_number,customer_name',
                'product:id,name,sku',
            ])
            ->when($request->sale_id, fn ($q) => $q->where('sale_id', $request->sale_id))
            ->latest()
            ->paginate(20);

        return response()->json($returns);
    }

    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|numeric|min:0.01',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $saleReturn = DB::transaction(function () use ($validated, $shopId) {
                $sale = Sale::where('shop_id', $shopId)
                    ->lockForUpdate()
                    ->with('items')
                    ->find($validated['sale_id']);

                if (!$sale) {
                    throw new \Exception('Sale not found.');
                }

                $product = Product::where('id', $validated['product_id'])
                    ->where('shop_id', $shopId)
                    ->lockForUpdate()
                    ->first();

                if (!$product) {
                    throw new \Exception('You do not have access to this product.');
                }

                $soldItem = $sale->items->firstWhere('product_id', (int) $validated['product_id']);

                if (!$soldItem) {
                    throw new \Exception('This product was not sold in that sale.');
                }

                $soldQty = (float) $sale->items
                    ->where('product_id', (int) $validated['product_id'])
                    ->sum('quantity');

                $alreadyReturned = (float) SaleReturn::where('sale_id', $sale->id)
                    ->where('product_id', $product->id)
                    ->sum('quantity');

                $quantity = (float) $validated['quantity'];

                if ($quantity > $soldQty - $alreadyReturned) {
                    throw new \Exception(
                        'Return quantity exceeds sold quantity. Sold: ' . $soldQty .
                        ', already returned: ' . $alreadyReturned . '.'
                    );
                }

                $amount = $quantity * (float) $soldItem->price;

                $saleReturn = SaleReturn::create([
                    'shop_id' => $shopId,
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'amount' => $amount,
                    'reason' => $validated['reason'] ?? null,
                ]);

                // Stock wapis aata hai.
                $product->increment('current_stock', $quantity);

                // StockMovement: existing model has no shop_id column,
                // only product_id / type / quantity / reference / note.
                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'return',
                    'quantity' => $quantity,
                    'reference' => $sale->invoice_number,
                    'note' => $validated['reason'] ?? 'Sale return',
                ]);

                // Sale ke totals kam karein; paid total se zyada nahi.
                $sale->total_amount = (float) $sale->total_amount - $amount;
                $sale->paid_amount = min((float) $sale->paid_amount, (float) $sale->total_amount);
                $sale->remaining_amount = (float) $sale->total_amount - (float) $sale->paid_amount;
                $sale->save();

                return $saleReturn->load(['sale:id,invoice_number,customer_name', 'product:id,name,sku']);
            });

            return response()->json($saleReturn, 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
