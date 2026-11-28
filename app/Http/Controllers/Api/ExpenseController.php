<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'category' => 'nullable|string|max:255',
        ]);

        $query = Expense::where('shop_id', $shopId)
            ->when($request->from, fn ($q) => $q->whereDate('expense_date', '>=', $request->from))
            ->when($request->to, fn ($q) => $q->whereDate('expense_date', '<=', $request->to))
            ->when($request->category, fn ($q) => $q->where('category', $request->category));

        $total = (float) (clone $query)->sum('amount');
        $count = (clone $query)->count();

        $expenses = $query->orderBy('expense_date', 'desc')
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'data' => $expenses->items(),
            'current_page' => $expenses->currentPage(),
            'last_page' => $expenses->lastPage(),
            'per_page' => $expenses->perPage(),
            'total' => $expenses->total(),
            'summary' => [
                'total_amount' => $total,
                'count' => $count,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'expense_date' => 'required|date',
            'note' => 'nullable|string|max:500',
        ]);

        $expense = Expense::create(array_merge($validated, [
            'shop_id' => $shopId,
        ]));

        return response()->json($expense, 201);
    }

    public function show(Request $request, Expense $expense)
    {
        if ($expense->shop_id !== $request->user()->shop_id) {
            return response()->json(['message' => 'Expense not found.'], 404);
        }

        return response()->json($expense);
    }

    public function update(Request $request, Expense $expense)
    {
        if ($expense->shop_id !== $request->user()->shop_id) {
            return response()->json(['message' => 'Expense not found.'], 404);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'expense_date' => 'required|date',
            'note' => 'nullable|string|max:500',
        ]);

        $expense->update($validated);

        return response()->json($expense);
    }

    public function destroy(Request $request, Expense $expense)
    {
        if ($expense->shop_id !== $request->user()->shop_id) {
            return response()->json(['message' => 'Expense not found.'], 404);
        }

        $expense->delete();

        return response()->json(['message' => 'Expense deleted.']);
    }
}
