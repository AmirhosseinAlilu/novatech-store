<?php

namespace App\Http\Resources\Admin\Integrations;

use App\Models\Integrations\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookDelivery
 */
final class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'endpoint_id' => $this->endpoint_id,
            'event_id' => $this->event_id,
            'event_type' => $this->event_type,
            'payload' => $this->payload,
            'status' => $this->status,
            'attempts' => (int) $this->attempts,
            'next_attempt_at' => $this->next_attempt_at?->toIso8601String(),
            'last_http_status' => $this->last_http_status,
            'last_duration_ms' => $this->last_duration_ms,
            'last_error' => $this->last_error,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'origin' => $this->origin,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
