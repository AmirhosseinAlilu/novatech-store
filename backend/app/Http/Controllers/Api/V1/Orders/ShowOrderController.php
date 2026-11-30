<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowOrderController extends Controller
{
    public function __invoke(Request $request, string $number): JsonResponse
    {
        $order = Order::query()
            ->where('number', $number)
            ->with('items.product', 'payments', 'histories', 'shipment')
            ->firstOrFail();

        if ($order->user_id !== $request->user()->id) {
            abort(404);
        }

        return ApiResponse::success(
            new OrderResource($order),
            ['server_time' => now()->toISOString()],
        );
    }
}
