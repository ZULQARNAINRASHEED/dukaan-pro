<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Get all products for current user's shop
     */
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $products = Product::with('category')
            ->where('shop_id', $shopId)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    /**
     * Create product
     */
    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'category_id' => [
                'required',
                'integer',
                'exists:categories,id',
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'sku' => [
                'nullable',
                'string',
                'max:100',
                'unique:products,sku',
            ],

            'unit' => [
                'required',
                'string',
                'max:50',
            ],

            'purchase_price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'sale_price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'current_stock' => [
                'required',
                'numeric',
                'min:0',
            ],

            'minimum_stock' => [
                'required',
                'numeric',
                'min:0',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Verify category belongs to current shop
        |--------------------------------------------------------------------------
        */

        $categoryExists = Category::where('id', $validated['category_id'])
            ->where('shop_id', $shopId)
            ->exists();

        if (!$categoryExists) {
            return response()->json([
                'success' => false,
                'message' => 'Category does not belong to your shop.',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | Add shop automatically
        |--------------------------------------------------------------------------
        */

        $validated['shop_id'] = $shopId;

        $product = Product::create($validated);

        $product->load('category');

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully.',
            'data' => $product,
        ], 201);
    }

    /**
     * Get single product
     */
    public function show(Request $request, Product $product)
    {
        /*
        |--------------------------------------------------------------------------
        | Security check
        |--------------------------------------------------------------------------
        */

        if ($product->shop_id !== $request->user()->shop_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this product.',
            ], 403);
        }

        $product->load('category');

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    /**
     * Update product
     */
    public function update(
        Request $request,
        Product $product
    ) {
        /*
        |--------------------------------------------------------------------------
        | Security check
        |--------------------------------------------------------------------------
        */

        if ($product->shop_id !== $request->user()->shop_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this product.',
            ], 403);
        }

        $validated = $request->validate([
            'category_id' => [
                'sometimes',
                'integer',
                'exists:categories,id',
            ],

            'name' => [
                'sometimes',
                'string',
                'max:255',
            ],

            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'sku')
                    ->ignore($product->id),
            ],

            'unit' => [
                'sometimes',
                'string',
                'max:50',
            ],

            'purchase_price' => [
                'sometimes',
                'numeric',
                'min:0',
            ],

            'sale_price' => [
                'sometimes',
                'numeric',
                'min:0',
            ],

            'current_stock' => [
                'sometimes',
                'numeric',
                'min:0',
            ],

            'minimum_stock' => [
                'sometimes',
                'numeric',
                'min:0',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | If category is being changed, verify shop ownership
        |--------------------------------------------------------------------------
        */

        if (isset($validated['category_id'])) {

            $categoryExists = Category::where(
                'id',
                $validated['category_id']
            )
                ->where(
                    'shop_id',
                    $request->user()->shop_id
                )
                ->exists();

            if (!$categoryExists) {
                return response()->json([
                    'success' => false,
                    'message' => 'Category does not belong to your shop.',
                ], 403);
            }
        }

        $product->update($validated);

        $product->load('category');

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully.',
            'data' => $product,
        ]);
    }

    /**
     * Delete product
     */
    public function destroy(
        Request $request,
        Product $product
    ) {
        /*
        |--------------------------------------------------------------------------
        | Security check
        |--------------------------------------------------------------------------
        */

        if ($product->shop_id !== $request->user()->shop_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this product.',
            ], 403);
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully.',
        ]);
    }
}