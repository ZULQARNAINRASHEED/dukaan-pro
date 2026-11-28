<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    /**
     * Get all purchases of logged-in user's shop
     */
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $purchases = Purchase::with('items.product')
            ->where('shop_id', $shopId)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $purchases,
        ]);
    }


    /**
     * Create purchase
     */
    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'supplier_name' => 'nullable|string|max:255',
            'paid_amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'items' => 'required|array|min:1',

            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.price' => 'required|numeric|min:0',
        ]);

        try {

            $purchase = DB::transaction(function () use (
                $validated,
                $shopId
            ) {

                $totalAmount = 0;

                /*
                |--------------------------------------------------------------------------
                | Check products belong to current shop
                |--------------------------------------------------------------------------
                */

                foreach ($validated['items'] as $item) {

                    $product = Product::where('id', $item['product_id'])
                        ->where('shop_id', $shopId)
                        ->first();

                    if (!$product) {
                        throw new \Exception(
                            'You do not have access to this product.'
                        );
                    }

                    $totalAmount +=
                        (float) $item['quantity'] *
                        (float) $item['price'];
                }


                /*
                |--------------------------------------------------------------------------
                | Payment check
                |--------------------------------------------------------------------------
                */

                $paidAmount = (float) $validated['paid_amount'];

                if ($paidAmount > $totalAmount) {
                    throw new \Exception(
                        'Paid amount cannot be greater than total amount.'
                    );
                }

                $remainingAmount =
                    $totalAmount - $paidAmount;


                /*
                |--------------------------------------------------------------------------
                | Create purchase
                |--------------------------------------------------------------------------
                */

                $purchase = Purchase::create([
                    'shop_id' => $shopId,

                    'invoice_number' =>
                        'PUR-' . now()->format('YmdHis'),

                    'supplier_name' =>
                        $validated['supplier_name'] ?? null,

                    'total_amount' =>
                        $totalAmount,

                    'paid_amount' =>
                        $paidAmount,

                    'remaining_amount' =>
                        $remainingAmount,

                    'note' =>
                        $validated['note'] ?? null,
                ]);


                /*
                |--------------------------------------------------------------------------
                | Create purchase items + increase stock
                |--------------------------------------------------------------------------
                */

                foreach ($validated['items'] as $item) {

                    $product = Product::where('id', $item['product_id'])
                        ->where('shop_id', $shopId)
                        ->lockForUpdate()
                        ->first();

                    if (!$product) {
                        throw new \Exception(
                            'You do not have access to this product.'
                        );
                    }

                    $quantity =
                        (float) $item['quantity'];

                    $price =
                        (float) $item['price'];

                    $itemTotal =
                        $quantity * $price;


                    $purchase->items()->create([
                        'product_id' =>
                            $product->id,

                        'quantity' =>
                            $quantity,

                        'price' =>
                            $price,

                        'total' =>
                            $itemTotal,
                    ]);


                    /*
                    | Increase stock
                    */

                    $product->increment(
                        'current_stock',
                        $quantity
                    );


                    /*
                    | Stock movement
                    */

                    StockMovement::create([
                        'product_id' =>
                            $product->id,

                        'type' =>
                            'purchase',

                        'quantity' =>
                            $quantity,

                        'reference' =>
                            $purchase->invoice_number,

                        'note' =>
                            'Stock added through purchase',
                    ]);
                }


                return $purchase->load('items.product');
            });


            return response()->json([
                'success' => true,
                'message' =>
                    'Purchase created successfully.',

                'data' => $purchase,
            ], 201);


        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }


    /**
     * Get single purchase
     */
    public function show(Request $request, string $id)
    {
        $shopId = $request->user()->shop_id;

        $purchase = Purchase::with('items.product')
            ->where('shop_id', $shopId)
            ->find($id);

        if (!$purchase) {

            return response()->json([
                'success' => false,
                'message' => 'Purchase not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $purchase,
        ]);
    }


    /**
     * Update purchase
     */
    public function update(Request $request, string $id)
    {
        return response()->json([
            'success' => false,
            'message' =>
                'Purchase update is not available yet.',
        ], 501);
    }


    /**
     * Delete purchase
     */
    public function destroy(Request $request, string $id)
    {
        return response()->json([
            'success' => false,
            'message' =>
                'Purchase deletion is not available yet.',
        ], 501);
    }
}