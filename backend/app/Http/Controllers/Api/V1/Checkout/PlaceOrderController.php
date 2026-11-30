<?php

namespace App\Http\Controllers\Api\V1\Checkout;

use App\Actions\Checkout\PlaceOrderAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/checkout/orders
 *
 * Turn the server cart into an order — the moment the customer commits.
 *
 * `Idempotency-Key` is the caller's dedup token, required so a retried
 * request, a double-click, or a network hiccup does not create two orders
 * for the same basket.
 */
final class PlaceOrderController extends Controller
{
    public function __invoke(PlaceOrderRequest $request, PlaceOrderAction $placeOrder): JsonResponse
    {
        $idempotencyKey = $request->header('Idempotency-Key');

        if ($idempotencyKey === null || $idempotencyKey === '') {
            return ApiResponse::error('idempotency_key_required', 'The Idempotency-Key header is required.', 422);
        }

        $data = $request->validated();
        $data['idempotency_key'] = $idempotencyKey;

        $result = $placeOrder->execute($request->user(), $data);

        $order = $result['order']->load('items', 'payments');

        if ($request->boolean('marketing_consent')) {
            \App\Services\Messaging\ConsentService::record(
                channel: 'sms',
                purpose: 'marketing',
                granted: true,
                source: 'checkout',
                user: $request->user(),
                recipient: $order->address_recipient_phone,
                ip: $request->ip(),
                userAgent: $request->userAgent()
            );
        }

        if ($result['replayed']) {
            return ApiResponse::success(new OrderResource($order), [], 200)
                ->header('Idempotent-Replayed', 'true');
        }

        return ApiResponse::created(new OrderResource($order));
    }
}
