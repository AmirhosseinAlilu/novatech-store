<?php

namespace App\Http\Controllers\Api\V1\Agent\Reports;

use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DailyReportController
{
    /**
     * GET /api/v1/agent/reports/daily
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $dateString = $validated['date'] ?? now()->toDateString();
        $date = Carbon::parse($dateString);
        $startOfDay = $date->copy()->startOfDay();
        $endOfDay = $date->copy()->endOfDay();

        $ordersQuery = Order::query()->whereBetween('created_at', [$startOfDay, $endOfDay]);

        $totalOrders = (clone $ordersQuery)->count();
        $paidOrders = (clone $ordersQuery)->where('status', 'paid')->count();
        $cancelledOrders = (clone $ordersQuery)->where('status', 'cancelled')->count();
        $grossRevenue = (int) (clone $ordersQuery)->where('status', 'paid')->sum('grand_total');

        $averageOrderValue = $paidOrders > 0 ? (int) round($grossRevenue / $paidOrders) : 0;

        // Top 3 categories by sales on that date
        $topCategories = OrderItem::query()
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('category_product', 'order_items.product_id', '=', 'category_product.product_id')
            ->join('categories', 'category_product.category_id', '=', 'categories.id')
            ->whereBetween('orders.created_at', [$startOfDay, $endOfDay])
            ->where('orders.status', 'paid')
            ->select('categories.id', 'categories.name', DB::raw('SUM(order_items.line_total) as revenue'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->limit(3)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'revenue' => (int) $row->revenue,
            ]);

        return ApiResponse::success([
            'report' => [
                'date' => $dateString,
                'orders_count' => $totalOrders,
                'paid_orders_count' => $paidOrders,
                'cancelled_orders_count' => $cancelledOrders,
                'gross_revenue' => $grossRevenue,
                'average_order_value' => $averageOrderValue,
                'top_categories' => $topCategories,
            ],
        ]);
    }
}
