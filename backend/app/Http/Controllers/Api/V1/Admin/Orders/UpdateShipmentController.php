<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Orders;

use App\Http\Requests\Admin\Orders\UpdateShipmentRequest;
use App\Models\Orders\Order;
use App\Models\Orders\Shipment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class UpdateShipmentController
{
    /**
     * POST /api/v1/admin/orders/{order}/shipment
     *
     * Create or update the order's shipment record with carrier and tracking
     * number. An order has at most one shipment in Phase 10; admin tooling in
     * Phase 12 decides whether partial shipments ever multiply it.
     */
    public function __invoke(
        UpdateShipmentRequest $request,
        Order $order,
    ): JsonResponse {
        $shipment = DB::transaction(function () use ($request, $order): Shipment {
            return $order->shipment()->updateOrCreate(
                ['order_id' => $order->id],
                [
                    'carrier' => $request->input('carrier'),
                    'tracking_number' => $request->input('tracking_number'),
                    'shipped_at' => $request->input('shipped_at') ?? now(),
                ],
            );
        });

        return ApiResponse::success(
            ['shipment' => [
                'id' => $shipment->id,
                'carrier' => $shipment->carrier,
                'tracking_number' => $shipment->tracking_number,
                'shipped_at' => $shipment->shipped_at->toIso8601String(),
            ]],
            __('Shipment details saved.'),
        );
    }
}
