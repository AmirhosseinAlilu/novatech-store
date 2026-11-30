<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Orders;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Http\Requests\Admin\Orders\TransitionOrderStatusRequest;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class TransitionOrderStatusController
{
    /**
     * POST /api/v1/admin/orders/{order}/transition
     *
     * Change the order's status via the state machine — from pending to paid,
     * paid to processing, processing to packed, etc. The action validates the
     * transition, logs the history row, and dispatches events.
     */
    public function __invoke(
        TransitionOrderStatusRequest $request,
        Order $order,
        TransitionOrderStatusAction $action,
    ): JsonResponse {
        $action->execute(
            $order,
            $request->enum('status', \App\Enums\OrderStatus::class),
            $request->input('note'),
            $request->user()->id,
        );

        return ApiResponse::success(
            ['order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status->value,
            ]],
            __('Order status updated.'),
        );
    }
}
