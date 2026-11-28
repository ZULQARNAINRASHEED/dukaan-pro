<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    /**
     * Get all sales of logged-in user's shop
     */
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $sales = Sale::with('items.product')
            ->where('shop_id', $shopId)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $sales,
        ]);
    }


    /**
     * Create sale
     */
    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'paid_amount' => 'required|numeric|min:0',
            'note' => 'nullable|string|max:1000',

            'items' => 'required|array|min:1',

            'items.*.product_id' => [
                'required',
                'exists:products,id',
            ],

            'items.*.quantity' => [
                'required',
                'numeric',
                'min:0.01',
            ],
        ]);

        try {

            $sale = DB::transaction(function () use (
                $validated,
                $shopId
            ) {

                /*
                |--------------------------------------------------------------------------
                | Group duplicate products
                |--------------------------------------------------------------------------
                */

                $items = collect($validated['items'])
                    ->groupBy('product_id')
                    ->map(function ($productItems) {

                        return [
                            'product_id' =>
                                $productItems->first()['product_id'],

                            'quantity' =>
                                $productItems->sum(
                                    fn ($item) =>
                                        (float) $item['quantity']
                                ),
                        ];
                    })
                    ->values()
                    ->all();


                /*
                |--------------------------------------------------------------------------
                | Check stock and calculate total
                |--------------------------------------------------------------------------
                */

                $totalAmount = 0;

                foreach ($items as $item) {

                    $product = Product::where('id', $item['product_id'])
                        ->where('shop_id', $shopId)
                        ->lockForUpdate()
                        ->first();

                    if (!$product) {
                        throw new \Exception(
                            'You do not have access to this product.'
                        );
                    }

                    if (!$product->is_active) {
                        throw new \Exception(
                            "Product {$product->name} is inactive."
                        );
                    }

                    $quantity = (float) $item['quantity'];

                    if (
                        (float) $product->current_stock < $quantity
                    ) {
                        throw new \Exception(
                            "Insufficient stock for {$product->name}. Available: {$product->current_stock}"
                        );
                    }

                    $totalAmount +=
                        (float) $product->sale_price * $quantity;
                }


                /*
                |--------------------------------------------------------------------------
                | Payment validation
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
                | Generate invoice and token
                |--------------------------------------------------------------------------
                */

                $invoiceNumber =
                    'SAL-' . now()->format('YmdHis');

                $tokenNumber =
                    'TOK-' .
                    now()->format('YmdHis') .
                    '-' .
                    random_int(100, 999);


                /*
                |--------------------------------------------------------------------------
                | Create sale
                |--------------------------------------------------------------------------
                */

                $sale = Sale::create([
                    'shop_id' => $shopId,

                    'invoice_number' =>
                        $invoiceNumber,

                    'token_number' =>
                        $tokenNumber,

                    'token_issued' =>
                        true,

                    'customer_name' =>
                        $validated['customer_name'] ?? null,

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
                | Create sale items + decrease stock
                |--------------------------------------------------------------------------
                */

                foreach ($items as $item) {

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
                        (float) $product->sale_price;

                    $itemTotal =
                        $price * $quantity;


                    $sale->items()->create([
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
                    |--------------------------------------------------------------------------
                    | Decrease stock
                    |--------------------------------------------------------------------------
                    */

                    $product->decrement(
                        'current_stock',
                        $quantity
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Stock movement
                    |--------------------------------------------------------------------------
                    */

                    StockMovement::create([
                        'product_id' =>
                            $product->id,

                        'type' =>
                            'sale',

                        'quantity' =>
                            $quantity,

                        'reference' =>
                            $invoiceNumber,

                        'note' =>
                            'Sale',
                    ]);
                }


                return $sale->load('items.product');
            });


            return response()->json([
                'success' => true,

                'message' =>
                    'Sale created successfully.',

                'data' =>
                    $sale,

            ], 201);


        } catch (\Exception $e) {

            return response()->json([
                'success' => false,

                'message' =>
                    $e->getMessage(),

            ], 422);
        }
    }


    /**
     * Show single sale
     */
    public function show(Request $request, string $id)
    {
        $shopId = $request->user()->shop_id;

        $sale = Sale::with('items.product')
            ->where('shop_id', $shopId)
            ->find($id);

        if (!$sale) {

            return response()->json([
                'success' => false,

                'message' =>
                    'Sale not found.',

            ], 404);
        }

        return response()->json([
            'success' => true,

            'data' =>
                $sale,

        ]);
    }


    /**
     * Update sale
     */
    public function update(Request $request, string $id)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'customer_name' =>
                'nullable|string|max:255',

            'paid_amount' =>
                'required|numeric|min:0',

            'note' =>
                'nullable|string|max:1000',

            'items' =>
                'required|array|min:1',

            'items.*.product_id' =>
                'required|exists:products,id',

            'items.*.quantity' =>
                'required|numeric|min:0.01',
        ]);


        try {

            $sale = DB::transaction(function () use (
                $validated,
                $id,
                $shopId
            ) {

                /*
                |--------------------------------------------------------------------------
                | Find sale
                |--------------------------------------------------------------------------
                */

                $sale = Sale::where('shop_id', $shopId)
                    ->lockForUpdate()
                    ->with('items')
                    ->find($id);

                if (!$sale) {
                    throw new \Exception(
                        'Sale not found.'
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Restore old stock
                |--------------------------------------------------------------------------
                */

                foreach ($sale->items as $oldItem) {

                    $product = Product::where(
                        'id',
                        $oldItem->product_id
                    )
                    ->where(
                        'shop_id',
                        $shopId
                    )
                    ->lockForUpdate()
                    ->first();

                    if ($product) {

                        $product->increment(
                            'current_stock',
                            $oldItem->quantity
                        );


                        StockMovement::create([
                            'product_id' =>
                                $product->id,

                            'type' =>
                                'return',

                            'quantity' =>
                                $oldItem->quantity,

                            'reference' =>
                                $sale->invoice_number,

                            'note' =>
                                'Sale edit - stock restored',
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Group duplicate products
                |--------------------------------------------------------------------------
                */

                $items = collect($validated['items'])
                    ->groupBy('product_id')
                    ->map(function ($productItems) {

                        return [
                            'product_id' =>
                                $productItems->first()['product_id'],

                            'quantity' =>
                                $productItems->sum(
                                    fn ($item) =>
                                        (float) $item['quantity']
                                ),
                        ];
                    })
                    ->values()
                    ->all();


                /*
                |--------------------------------------------------------------------------
                | Check new stock + calculate total
                |--------------------------------------------------------------------------
                */

                $totalAmount = 0;

                foreach ($items as $item) {

                    $product = Product::where(
                        'id',
                        $item['product_id']
                    )
                    ->where(
                        'shop_id',
                        $shopId
                    )
                    ->lockForUpdate()
                    ->first();

                    if (!$product) {
                        throw new \Exception(
                            'You do not have access to this product.'
                        );
                    }

                    if (!$product->is_active) {

                        throw new \Exception(
                            "Product {$product->name} is inactive."
                        );
                    }

                    $quantity =
                        (float) $item['quantity'];

                    if (
                        (float) $product->current_stock <
                        $quantity
                    ) {

                        throw new \Exception(
                            "Insufficient stock for {$product->name}. Available: {$product->current_stock}"
                        );
                    }

                    $totalAmount +=
                        (float) $product->sale_price *
                        $quantity;
                }


                /*
                |--------------------------------------------------------------------------
                | Payment validation
                |--------------------------------------------------------------------------
                */

                $paidAmount =
                    (float) $validated['paid_amount'];

                if ($paidAmount > $totalAmount) {

                    throw new \Exception(
                        'Paid amount cannot be greater than total amount.'
                    );
                }

                $remainingAmount =
                    $totalAmount - $paidAmount;


                /*
                |--------------------------------------------------------------------------
                | Update sale
                |--------------------------------------------------------------------------
                */

                $sale->update([
                    'customer_name' =>
                        $validated['customer_name'] ?? null,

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
                | Delete old sale items
                |--------------------------------------------------------------------------
                */

                $sale->items()->delete();


                /*
                |--------------------------------------------------------------------------
                | Create new sale items
                |--------------------------------------------------------------------------
                */

                foreach ($items as $item) {

                    $product = Product::where(
                        'id',
                        $item['product_id']
                    )
                    ->where(
                        'shop_id',
                        $shopId
                    )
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
                        (float) $product->sale_price;

                    $itemTotal =
                        $price * $quantity;


                    $sale->items()->create([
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
                    |--------------------------------------------------------------------------
                    | Decrease stock
                    |--------------------------------------------------------------------------
                    */

                    $product->decrement(
                        'current_stock',
                        $quantity
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Stock movement
                    |--------------------------------------------------------------------------
                    */

                    StockMovement::create([
                        'product_id' =>
                            $product->id,

                        'type' =>
                            'sale',

                        'quantity' =>
                            $quantity,

                        'reference' =>
                            $sale->invoice_number,

                        'note' =>
                            'Sale updated',
                    ]);
                }


                return $sale->load('items.product');
            });


            return response()->json([
                'success' => true,

                'message' =>
                    'Sale updated successfully.',

                'data' =>
                    $sale,

            ]);


        } catch (\Exception $e) {

            return response()->json([
                'success' => false,

                'message' =>
                    $e->getMessage(),

            ], 422);
        }
    }


    /**
     * Delete sale
     */
    public function destroy(Request $request, string $id)
    {
        $shopId = $request->user()->shop_id;

        try {

            DB::transaction(function () use (
                $id,
                $shopId
            ) {

                /*
                |--------------------------------------------------------------------------
                | Find sale
                |--------------------------------------------------------------------------
                */

                $sale = Sale::where('shop_id', $shopId)
                    ->lockForUpdate()
                    ->with('items')
                    ->find($id);

                if (!$sale) {

                    throw new \Exception(
                        'Sale not found.'
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Restore stock
                |--------------------------------------------------------------------------
                */

                foreach ($sale->items as $item) {

                    $product = Product::where(
                        'id',
                        $item->product_id
                    )
                    ->where(
                        'shop_id',
                        $shopId
                    )
                    ->lockForUpdate()
                    ->first();

                    if ($product) {

                        $product->increment(
                            'current_stock',
                            $item->quantity
                        );


                        /*
                        |--------------------------------------------------------------------------
                        | Stock movement
                        |--------------------------------------------------------------------------
                        */

                        StockMovement::create([
                            'product_id' =>
                                $product->id,

                            'type' =>
                                'return',

                            'quantity' =>
                                $item->quantity,

                            'reference' =>
                                $sale->invoice_number,

                            'note' =>
                                'Sale deleted - stock restored',
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Delete sale items
                |--------------------------------------------------------------------------
                */

                $sale->items()->delete();


                /*
                |--------------------------------------------------------------------------
                | Delete sale
                |--------------------------------------------------------------------------
                */

                $sale->delete();
            });


            return response()->json([
                'success' => true,

                'message' =>
                    'Sale deleted successfully.',
            ]);


        } catch (\Exception $e) {

            return response()->json([
                'success' => false,

                'message' =>
                    $e->getMessage(),

            ], 422);
        }
    }
}