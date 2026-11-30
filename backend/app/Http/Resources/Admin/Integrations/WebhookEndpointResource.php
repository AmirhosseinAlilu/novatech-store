<?php

namespace App\Http\Resources\Admin\Integrations;

use App\Models\Integrations\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookEndpoint
 */
final class WebhookEndpointResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'events' => $this->events ?? [],
            'include_contact' => (bool) $this->include_contact,
            'is_active' => (bool) $this->is_active,
            'consecutive_failures' => (int) $this->consecutive_failures,
            'disabled_at' => $this->disabled_at?->toIso8601String(),
            'disabled_reason' => $this->disabled_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
