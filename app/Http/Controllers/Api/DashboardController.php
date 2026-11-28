<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Purchase;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $today = now()->toDateString();

        // Current logged-in user's shop
        $shopId = $request->user()->shop_id;

        // Optional date filter
        $selectedDate = $request->query('date');

        // =====================================================
        // PRODUCTS
        // =====================================================

        $totalProducts = Product::where('shop_id', $shopId)
            ->count();

        $totalStock = Product::where('shop_id', $shopId)
            ->sum('current_stock');

        $lowStock = Product::where('shop_id', $shopId)
            ->whereColumn(
                'current_stock',
                '<=',
                'minimum_stock'
            )
            ->count();

        // =====================================================
        // TODAY SALES
        // =====================================================

        $todaySales = Sale::where('shop_id', $shopId)
            ->whereDate('created_at', $today)
            ->sum('total_amount');

        $todayReceived = Sale::where('shop_id', $shopId)
            ->whereDate('created_at', $today)
            ->sum('paid_amount');

        $todayPending = Sale::where('shop_id', $shopId)
            ->whereDate('created_at', $today)
            ->sum('remaining_amount');

        // =====================================================
        // TODAY PURCHASES
        // =====================================================

        $todayPurchases = Purchase::where('shop_id', $shopId)
            ->whereDate('created_at', $today)
            ->sum('total_amount');

        $todayPurchasePaid = Purchase::where('shop_id', $shopId)
            ->whereDate('created_at', $today)
            ->sum('paid_amount');

        $todayPurchasePending = Purchase::where('shop_id', $shopId)
            ->whereDate('created_at', $today)
            ->sum('remaining_amount');

        // =====================================================
        // ALL TIME SALES
        // =====================================================

        $totalSales = Sale::where('shop_id', $shopId)
            ->sum('total_amount');

        $totalReceived = Sale::where('shop_id', $shopId)
            ->sum('paid_amount');

        $totalPending = Sale::where('shop_id', $shopId)
            ->sum('remaining_amount');

        // =====================================================
        // ALL TIME PURCHASES
        // =====================================================

        $totalPurchases = Purchase::where('shop_id', $shopId)
            ->sum('total_amount');

        $totalPurchasePaid = Purchase::where('shop_id', $shopId)
            ->sum('paid_amount');

        $totalPurchasePending = Purchase::where('shop_id', $shopId)
            ->sum('remaining_amount');

        // =====================================================
        // DAILY SALES HISTORY
        // =====================================================

        $dailySalesQuery = Sale::where('shop_id', $shopId)
            ->selectRaw(
                'DATE(created_at) as date,
                 SUM(total_amount) as total_sales,
                 SUM(paid_amount) as total_received,
                 SUM(remaining_amount) as total_pending,
                 COUNT(*) as transactions'
            );

        if ($selectedDate) {
            $dailySalesQuery->whereDate(
                'created_at',
                $selectedDate
            );
        }

        $dailySales = $dailySalesQuery
            ->groupByRaw('DATE(created_at)')
            ->orderByDesc('date')
            ->get();

        // =====================================================
        // DAILY PURCHASE HISTORY
        // =====================================================

        $dailyPurchasesQuery = Purchase::where('shop_id', $shopId)
            ->selectRaw(
                'DATE(created_at) as date,
                 SUM(total_amount) as total_purchases,
                 SUM(paid_amount) as total_paid,
                 SUM(remaining_amount) as total_pending,
                 COUNT(*) as transactions'
            );

        if ($selectedDate) {
            $dailyPurchasesQuery->whereDate(
                'created_at',
                $selectedDate
            );
        }

        $dailyPurchases = $dailyPurchasesQuery
            ->groupByRaw('DATE(created_at)')
            ->orderByDesc('date')
            ->get();

        // =====================================================
        // RECENT SALES
        // =====================================================

        $recentSales = Sale::where('shop_id', $shopId)
            ->with('items.product')
            ->latest()
            ->limit(10)
            ->get();

        // =====================================================
        // LOW STOCK PRODUCTS
        // =====================================================

        $lowStockProducts = Product::where('shop_id', $shopId)
            ->whereColumn(
                'current_stock',
                '<=',
                'minimum_stock'
            )
            ->orderBy('current_stock')
            ->get();

        // =====================================================
        // RESPONSE
        // =====================================================

        return response()->json([

            'success' => true,

            'selected_date' => $selectedDate,

            'summary' => [

                'total_products' =>
                    $totalProducts,

                'total_stock' =>
                    $totalStock,

                'low_stock_products' =>
                    $lowStock,

                // TODAY SALES

                'today_sales' =>
                    $todaySales,

                'today_received' =>
                    $todayReceived,

                'today_remaining' =>
                    $todayPending,

                // TODAY PURCHASES

                'today_purchases' =>
                    $todayPurchases,

                'today_purchase_paid' =>
                    $todayPurchasePaid,

                'today_purchase_pending' =>
                    $todayPurchasePending,

                // ALL SALES

                'total_sales' =>
                    $totalSales,

                'total_received' =>
                    $totalReceived,

                'total_pending' =>
                    $totalPending,

                // ALL PURCHASES

                'total_purchases' =>
                    $totalPurchases,

                'total_purchase_paid' =>
                    $totalPurchasePaid,

                'total_purchase_pending' =>
                    $totalPurchasePending,
            ],

            // DAILY HISTORY

            'daily_sales' =>
                $dailySales,

            'daily_purchases' =>
                $dailyPurchases,

            // RECENT SALES

            'recent_sales' =>
                $recentSales,

            // LOW STOCK

            'low_stock_items' =>
                $lowStockProducts,
        ]);
    }
}