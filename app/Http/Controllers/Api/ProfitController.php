<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfitController extends Controller
{
    /**
     * GET /reports/profit?from=2026-11-01&to=2026-11-28
     * Default range: last 30 days (including today).
     * Profit per item = (sale price - purchase price) x quantity.
     * Sale returns in the range are deducted (amount from sales,
     * cost at purchase price).
     */
    public function index(Request $request)
    {
        $shopId = $request->user()->shop_id;

        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        $from = $request->from
            ? \Carbon\Carbon::parse($request->from)->startOfDay()
            : now()->subDays(29)->startOfDay();
        $to = $request->to
            ? \Carbon\Carbon::parse($request->to)->endOfDay()
            : now()->endOfDay();

        // --- Sales profit, grouped by day ---
        $dailySales = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.shop_id', $shopId)
            ->whereBetween('sales.created_at', [$from, $to])
            ->selectRaw('DATE(sales.created_at) as date')
            ->selectRaw('SUM(sale_items.total) as sales')
            ->selectRaw('SUM(sale_items.quantity * products.purchase_price) as cost')
            ->selectRaw('SUM(sale_items.total - sale_items.quantity * products.purchase_price) as profit')
            ->groupByRaw('DATE(sales.created_at)')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        // --- Returns in range, grouped by day (deducted below) ---
        $dailyReturns = DB::table('sale_returns')
            ->join('products', 'products.id', '=', 'sale_returns.product_id')
            ->where('sale_returns.shop_id', $shopId)
            ->whereBetween('sale_returns.created_at', [$from, $to])
            ->selectRaw('DATE(sale_returns.created_at) as date')
            ->selectRaw('SUM(sale_returns.amount) as sales')
            ->selectRaw('SUM(sale_returns.quantity * products.purchase_price) as cost')
            ->selectRaw('SUM(sale_returns.amount - sale_returns.quantity * products.purchase_price) as profit')
            ->groupByRaw('DATE(sale_returns.created_at)')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        // --- Top products by profit ---
        $topProducts = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.shop_id', $shopId)
            ->whereBetween('sales.created_at', [$from, $to])
            ->selectRaw('products.id as product_id, products.name as product_name')
            ->selectRaw('SUM(sale_items.quantity) as qty_sold')
            ->selectRaw('SUM(sale_items.total) as sales')
            ->selectRaw('SUM(sale_items.total - sale_items.quantity * products.purchase_price) as profit')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('profit')
            ->limit(10)
            ->get();

        // Returns deducted from top products too.
        $returnedByProduct = DB::table('sale_returns')
            ->join('products', 'products.id', '=', 'sale_returns.product_id')
            ->where('sale_returns.shop_id', $shopId)
            ->whereBetween('sale_returns.created_at', [$from, $to])
            ->selectRaw('products.id as product_id')
            ->selectRaw('SUM(sale_returns.quantity) as qty')
            ->selectRaw('SUM(sale_returns.amount) as sales')
            ->selectRaw('SUM(sale_returns.amount - sale_returns.quantity * products.purchase_price) as profit')
            ->groupBy('products.id')
            ->get()
            ->keyBy('product_id');

        $topProducts = $topProducts->map(function ($row) use ($returnedByProduct) {
            $ret = $returnedByProduct->get($row->product_id);
            if ($ret) {
                $row->qty_sold = (float) $row->qty_sold - (float) $ret->qty;
                $row->sales = (float) $row->sales - (float) $ret->sales;
                $row->profit = (float) $row->profit - (float) $ret->profit;
            } else {
                $row->qty_sold = (float) $row->qty_sold;
                $row->sales = (float) $row->sales;
                $row->profit = (float) $row->profit;
            }

            return $row;
        })->filter(fn ($row) => $row->qty_sold > 0)->values();

        // --- Merge daily sales + returns into one daily list ---
        $daily = [];
        $totalSales = 0.0;
        $totalCost = 0.0;
        $totalProfit = 0.0;

        foreach ($dailySales as $date => $row) {
            $ret = $dailyReturns->get($date);
            $sales = (float) $row->sales - ($ret ? (float) $ret->sales : 0);
            $cost = (float) $row->cost - ($ret ? (float) $ret->cost : 0);
            $profit = (float) $row->profit - ($ret ? (float) $ret->profit : 0);

            $daily[] = [
                'date' => $date,
                'sales' => round($sales, 2),
                'cost' => round($cost, 2),
                'profit' => round($profit, 2),
            ];
            $totalSales += $sales;
            $totalCost += $cost;
            $totalProfit += $profit;
        }

        // Days that only have returns (no sales that day).
        foreach ($dailyReturns as $date => $ret) {
            if (!isset($dailySales[$date])) {
                $sales = -(float) $ret->sales;
                $cost = -(float) $ret->cost;
                $profit = -(float) $ret->profit;
                $daily[] = [
                    'date' => $date,
                    'sales' => round($sales, 2),
                    'cost' => round($cost, 2),
                    'profit' => round($profit, 2),
                ];
                $totalSales += $sales;
                $totalCost += $cost;
                $totalProfit += $profit;
            }
        }

        usort($daily, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => [
                'total_sales' => round($totalSales, 2),
                'total_cost' => round($totalCost, 2),
                'total_profit' => round($totalProfit, 2),
                'profit_margin' => $totalSales > 0
                    ? round($totalProfit / $totalSales * 100, 2)
                    : 0,
            ],
            'daily' => $daily,
            'top_products' => $topProducts,
        ]);
    }
}
