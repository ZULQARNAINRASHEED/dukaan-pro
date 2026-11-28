<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $suppliers = Supplier::where('shop_id', $shopId)
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($q2) use ($request) {
                    $q2->where('name', 'like', '%' . $request->search . '%')
                        ->orWhere('phone', 'like', '%' . $request->search . '%')
                        ->orWhere('company', 'like', '%' . $request->search . '%');
                });
            })
            ->latest()
            ->paginate(20);

        return response()->json($suppliers);
    }

    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('suppliers')->where('shop_id', $shopId),
            ],
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'company' => 'nullable|string|max:255',
        ]);

        $supplier = Supplier::create(array_merge($validated, [
            'shop_id' => $shopId,
        ]));

        return response()->json($supplier, 201);
    }

    public function show(Request $request, Supplier $supplier)
    {
        if ($supplier->shop_id !== $request->user()->shop_id) {
            return response()->json(['message' => 'Supplier not found.'], 404);
        }

        return response()->json($supplier);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $shopId = $request->user()->shop_id;

        if ($supplier->shop_id !== $shopId) {
            return response()->json(['message' => 'Supplier not found.'], 404);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('suppliers')->where('shop_id', $shopId)->ignore($supplier->id),
            ],
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'company' => 'nullable|string|max:255',
        ]);

        $supplier->update($validated);

        return response()->json($supplier);
    }

    public function destroy(Request $request, Supplier $supplier)
    {
        if ($supplier->shop_id !== $request->user()->shop_id) {
            return response()->json(['message' => 'Supplier not found.'], 404);
        }

        $supplier->delete();

        return response()->json(['message' => 'Supplier deleted.']);
    }
}
