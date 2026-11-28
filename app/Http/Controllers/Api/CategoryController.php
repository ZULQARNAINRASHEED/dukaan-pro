<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    // =========================
    // GET CATEGORIES
    // =========================

    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $categories = Category::where('shop_id', $shopId)
            ->withCount('products')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }


    // =========================
    // CREATE CATEGORY
    // =========================

    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',

                Rule::unique('categories', 'name')
                    ->where(function ($query) use ($shopId) {
                        return $query->where(
                            'shop_id',
                            $shopId
                        );
                    }),
            ],

            'description' =>
                'nullable|string',
        ]);


        $category = Category::create([
            'name' =>
                $validated['name'],

            'description' =>
                $validated['description'] ?? null,

            'shop_id' =>
                $shopId,
        ]);


        return response()->json([
            'success' => true,

            'message' =>
                'Category created successfully.',

            'data' =>
                $category,

        ], 201);
    }


    // =========================
    // SHOW CATEGORY
    // =========================

    public function show(
        Request $request,
        Category $category
    ) {
        if (
            $category->shop_id !==
            $request->user()->shop_id
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Unauthorized access.',
            ], 403);
        }


        $category->load('products');


        return response()->json([
            'success' => true,

            'data' =>
                $category,
        ]);
    }


    // =========================
    // UPDATE CATEGORY
    // =========================

    public function update(
        Request $request,
        Category $category
    ) {
        if (
            $category->shop_id !==
            $request->user()->shop_id
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Unauthorized access.',
            ], 403);
        }


        $shopId =
            $request->user()->shop_id;


        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',

                Rule::unique(
                    'categories',
                    'name'
                )
                    ->where(function ($query) use ($shopId) {
                        return $query->where(
                            'shop_id',
                            $shopId
                        );
                    })
                    ->ignore($category->id),
            ],

            'description' =>
                'nullable|string',
        ]);


        $category->update($validated);


        return response()->json([
            'success' => true,

            'message' =>
                'Category updated successfully.',

            'data' =>
                $category,
        ]);
    }


    // =========================
    // DELETE CATEGORY
    // =========================

    public function destroy(
        Request $request,
        Category $category
    ) {
        if (
            $category->shop_id !==
            $request->user()->shop_id
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Unauthorized access.',
            ], 403);
        }


        $category->delete();


        return response()->json([
            'success' => true,

            'message' =>
                'Category deleted successfully.',
        ]);
    }
}