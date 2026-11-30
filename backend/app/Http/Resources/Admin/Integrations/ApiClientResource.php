<?php

namespace App\Http\Resources\Admin\Integrations;

use App\Models\Integrations\ApiClient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApiClient
 */
final class ApiClientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'key_id' => $this->key_id,
            'scopes' => $this->scopes ?? [],
            'ip_allowlist' => $this->ip_allowlist ?? [],
            'is_active' => (bool) $this->is_active,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'failed_attempts' => (int) $this->failed_attempts,
            'is_locked' => $this->isLocked(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
