<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\WebhookDeliveryResource;
use App\Models\Integrations\WebhookDelivery;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ResendWebhookDeliveryController
{
    public function __invoke(Request $request, WebhookDelivery $delivery): JsonResponse
    {
        $newDelivery = WebhookDelivery::create([
            'endpoint_id' => $delivery->endpoint_id,
            'event_id' => $delivery->event_id,
            'event_type' => $delivery->event_type,
            'payload' => $delivery->payload,
            'status' => 'pending',
            'attempts' => 0,
            'origin' => 'manual',
            'next_attempt_at' => now(),
        ]);

        AuditLogger::record(
            'webhook_delivery.resend',
            'webhook_delivery',
            $newDelivery->id,
            $request->user()?->id,
            ['original_delivery_id' => $delivery->id, 'event_id' => $delivery->event_id]
        );

        return ApiResponse::created(new WebhookDeliveryResource($newDelivery));
    }
}
