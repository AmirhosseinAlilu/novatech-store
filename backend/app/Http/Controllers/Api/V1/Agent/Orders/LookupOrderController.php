<?php

namespace App\Http\Controllers\Api\V1\Agent\Orders;

use App\Models\Integrations\ApiClient;
use App\Models\Orders\Order;
use App\Services\Integrations\OrderLookupThrottler;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LookupOrderController
{
    /**
     * POST /api/v1/agent/orders/lookup
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        // 1. Enforce 5-failure lockout
        if ($client) {
            OrderLookupThrottler::checkLockout($client);
        }

        $validated = $request->validate([
            'order_number' => ['nullable', 'string', 'max:64'],
            'number' => ['nullable', 'string', 'max:64'],
            'phone_last4' => ['nullable', 'string', 'regex:/^[0-9]{4}$/'],
            'email' => ['nullable', 'email'],
        ]);

        $orderNumber = $validated['order_number'] ?? $validated['number'] ?? null;
        $phoneLast4 = $validated['phone_last4'] ?? null;
        $email = $validated['email'] ?? null;

        if (empty($orderNumber) || (empty($phoneLast4) && empty($email))) {
            return ApiResponse::error('VALIDATION_ERROR', __('Order number along with phone number (last 4 digits) or email is required.'), 422);
        }

        $startTime = microtime(true);

        $order = Order::query()
            ->where('number', $orderNumber)
            ->with(['items', 'shipment', 'user'])
            ->first();

        $verified = false;

        if ($order) {
            if ($phoneLast4 !== null) {
                $phones = array_filter([
                    $order->address_recipient_phone,
                    $order->customer_phone,
                ]);

                foreach ($phones as $phone) {
                    $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
                    if (strlen($digits) >= 4 && substr($digits, -4) === $phoneLast4) {
                        $verified = true;
                        break;
                    }
                }
            } elseif ($email !== null) {
                $targetEmail = strtolower(trim($email));
                $emails = array_filter([
                    $order->customer_email,
                    $order->user?->email,
                ]);

                foreach ($emails as $e) {
                    if (strtolower(trim((string) $e)) === $targetEmail) {
                        $verified = true;
                        break;
                    }
                }
            }
        }

        if (! $order || ! $verified) {
            if ($client) {
                OrderLookupThrottler::recordFailure($client);
            }
            OrderLookupThrottler::equalizeTiming($startTime);

            return ApiResponse::error('ORDER_NOT_FOUND', __('Order not found.'), 404);
        }

        if ($client) {
            OrderLookupThrottler::recordSuccess($client);
        }
        OrderLookupThrottler::equalizeTiming($startTime);

        $trackingCode = $order->shipment?->tracking_code;

        $items = $order->items->map(fn ($item) => [
            'name' => $item->product_name ?? '',
            'sku' => $item->sku ?? '',
            'quantity' => (int) $item->quantity,
        ]);

        return ApiResponse::success([
            'order' => [
                'number' => $order->number,
                'status' => (string) ($order->status->value ?? $order->status),
                'placed_at' => $order->placed_at?->toIso8601ZuluString() ?? $order->created_at?->toIso8601ZuluString(),
                'paid_at' => $order->paid_at?->toIso8601ZuluString(),
                'shipping_method' => $order->shipping_method_name,
                'tracking_code' => $trackingCode,
                'province' => $order->address_province,
                'city' => $order->address_city,
                'items' => $items,
                'totals' => [
                    'subtotal' => (int) $order->subtotal,
                    'discount_total' => (int) (($order->coupon_discount_total ?? 0) + ($order->product_discount_total ?? 0)),
                    'shipping_total' => (int) ($order->shipping_total ?? 0),
                    'grand_total' => (int) $order->grand_total,
                ],
            ],
        ]);
    }
}
