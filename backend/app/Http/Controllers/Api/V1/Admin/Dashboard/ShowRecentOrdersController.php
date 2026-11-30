<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/dashboard/recent-orders — the ten latest placed orders.
 *
 * Permission `dashboard.view`. Read-mostly, minimal shape — the full admin
 * order list (M4) carries the heavy filtering and paging.
 */
final class ShowRecentOrdersController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $orders = Order::query()
            ->with('user:id,name')
            ->latest('placed_at')
            ->limit(10)
            ->get(['id', 'number', 'user_id', 'status', 'grand_total', 'paid_at', 'placed_at']);

        return ApiResponse::success($orders->map(fn (Order $order): array => [
            'id' => $order->id,
            'number' => $order->number,
            'customer' => $order->user?->name ?? $order->customer_name,
            'status' => $order->status->value,
            'grand_total' => $order->grand_total,
            'paid' => $order->paid_at?->toIso8601String(),
            'placed' => $order->placed_at->toIso8601String(),
        ])->all());
    }
}
