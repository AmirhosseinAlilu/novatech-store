<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Orders;

use App\Http\Resources\Admin\AdminOrderDetailResource;
use App\Models\Orders\Order;
use Illuminate\Http\JsonResponse;

final class ShowOrderController
{
    /**
     * GET /api/v1/admin/orders/{order}
     *
     * Show order with full details: items, payments, status history, notes,
     * shipment, customer info, address.
     */
    public function __invoke(Order $order): JsonResponse
    {
        $order->load([
            'items',
            'payments',
            'histories.user',
            'notes.user',
            'shipment',
        ]);

        return response()->json([
            'data' => new AdminOrderDetailResource($order),
        ]);
    }
}
