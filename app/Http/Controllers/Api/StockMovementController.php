<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockMovementController extends Controller
{
    /**
     * Get stock movements for current shop
     */
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $movements = StockMovement::with('product')
            ->whereHas('product', function ($query) use ($shopId) {
                $query->where('shop_id', $shopId);
            })
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $movements,
        ]);
    }

    /**
     * Create stock movement
     */
    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:purchase,sale,return,adjustment',
            'quantity' => 'required|numeric|min:0.01',
            'reference' => 'nullable|string|max:255',
            'note' => 'nullable|string',
        ]);

        $result = DB::transaction(function () use ($validated, $shopId) {

            $product = Product::lockForUpdate()
                ->where('id', $validated['product_id'])
                ->where('shop_id', $shopId)
                ->first();

            if (!$product) {
                abort(403, 'You do not have access to this product.');
            }

            $quantity = (float) $validated['quantity'];

            if ($validated['type'] === 'sale') {

                if ($product->current_stock < $quantity) {
                    abort(422, 'Insufficient stock.');
                }

                $product->current_stock -= $quantity;

            } elseif (
                $validated['type'] === 'purchase' ||
                $validated['type'] === 'return'
            ) {

                $product->current_stock += $quantity;

            } elseif ($validated['type'] === 'adjustment') {

                $product->current_stock = $quantity;
            }

            $product->save();

            $movement = StockMovement::create($validated);

            return $movement->load('product');
        });

        return response()->json([
            'success' => true,
            'message' => 'Stock movement created successfully.',
            'data' => $result,
        ], 201);
    }

    /**
     * Get single stock movement
     */
    public function show(Request $request, string $id)
    {
        $shopId = $request->user()->shop_id;

        $movement = StockMovement::with('product')
            ->where('id', $id)
            ->whereHas('product', function ($query) use ($shopId) {
                $query->where('shop_id', $shopId);
            })
            ->first();

        if (!$movement) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this stock movement.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $movement,
        ]);
    }

    /**
     * Stock movements should not be edited
     */
    public function update(Request $request, string $id)
    {
        return response()->json([
            'success' => false,
            'message' => 'Stock movements should not be edited. Create a new adjustment instead.',
        ], 405);
    }

    /**
     * Stock movements cannot be deleted
     */
    public function destroy(Request $request, string $id)
    {
        return response()->json([
            'success' => false,
            'message' => 'Stock movements cannot be deleted.',
        ], 405);
    }
}