<?php

namespace Database\Factories;

use App\Models\Integrations\ApiClient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiClient>
 */
class ApiClientFactory extends Factory
{
    protected $model = ApiClient::class;

    public function definition(): array
    {
        $keyId = Str::lower(Str::random(16));
        $secret = Str::random(40);

        return [
            'name' => 'Agent ' . fake()->company(),
            'key_id' => $keyId,
            'secret_hash' => hash('sha256', $secret),
            'scopes' => ['catalog:read', 'orders:lookup', 'inventory:read', 'reports:read', 'reviews:read', 'drafts:write', 'notes:write'],
            'ip_allowlist' => null,
            'is_active' => true,
            'expires_at' => null,
            'failed_attempts' => 0,
            'locked_until' => null,
        ];
    }
}
