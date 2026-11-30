<?php

use App\Models\Integrations\ApiClient;
use App\Models\Integrations\ApiClientAudit;
use App\Models\User;
use App\Services\Integrations\ApiClientService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    SettingService::set('integrations.enabled', true);
});

it('authenticates valid api client with standard bearer key', function () {
    $result = ApiClientService::createClient([
        'name' => 'Test Automation Agent',
        'scopes' => ['catalog:read'],
    ]);

    $client = $result['client'];
    $key = $result['key'];

    $response = $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.ping', 'pong');

    $client->refresh();
    expect($client->last_used_at)->not->toBeNull()
        ->and($client->last_used_ip_hash)->not->toBeNull();

    // Verify audit log row
    expect(ApiClientAudit::where('client_id', $client->id)->count())->toBe(1);
    $audit = ApiClientAudit::where('client_id', $client->id)->first();
    expect($audit->route)->toBe('api/v1/agent/ping')
        ->and($audit->status)->toBe(200);
});

it('rejects invalid key format and unknown key id with 401', function () {
    $this->withHeader('Authorization', 'Bearer invalid-token')
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');

    $this->withHeader('Authorization', 'Bearer shk_test_unknownkeyid1234_abcdef1234567890123456789012345678901234567')
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');
});

it('rejects invalid secret and locks client after 10 consecutive failures', function () {
    $result = ApiClientService::createClient([
        'name' => 'Failing Agent',
        'scopes' => ['catalog:read'],
    ]);

    $client = $result['client'];
    $badKey = "shk_test_{$client->key_id}_wrongsecret123456789012345678901234567890123";

    for ($i = 0; $i < 9; $i++) {
        $this->withHeader('Authorization', "Bearer {$badKey}")
            ->getJson('/api/v1/agent/ping')
            ->assertStatus(401)
            ->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');
    }

    $client->refresh();
    expect($client->isLocked())->toBeFalse();

    // 10th failure triggers 15m lockout
    $this->withHeader('Authorization', "Bearer {$badKey}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401);

    $client->refresh();
    expect($client->isLocked())->toBeTrue()
        ->and($client->locked_until->isFuture())->toBeTrue();

    // Now even correct key is rejected while locked
    $this->withHeader('Authorization', "Bearer {$result['key']}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'CLIENT_LOCKED');
});

it('rejects inactive or expired client', function () {
    $result = ApiClientService::createClient([
        'name' => 'Inactive Agent',
        'scopes' => ['catalog:read'],
    ]);
    $client = $result['client'];
    $key = $result['key'];

    $client->update(['is_active' => false]);

    $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'CLIENT_INACTIVE');

    $client->update(['is_active' => true, 'expires_at' => now()->subDay()]);

    $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'CLIENT_EXPIRED');
});

it('enforces cidr allowlist', function () {
    $result = ApiClientService::createClient([
        'name' => 'Restricted IP Agent',
        'scopes' => ['catalog:read'],
        'ip_allowlist' => ['10.0.0.0/24'],
    ]);

    $key = $result['key'];

    // Local request (127.0.0.1) does not match 10.0.0.0/24
    $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(403)
        ->assertJsonPath('errors.0.code', 'IP_NOT_ALLOWED');

    // Matching IP
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.42'])
        ->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping')
        ->assertOk();
});

it('enforces rate limiting per client with Retry-After header', function () {
    $result = ApiClientService::createClient([
        'name' => 'Burst Agent',
        'scopes' => ['catalog:read'],
    ]);
    $client = $result['client'];
    $key = $result['key'];

    RateLimiter::clear("api_client_rate:{$client->id}");

    // Fill the rate limit bucket (60)
    for ($i = 0; $i < 60; $i++) {
        RateLimiter::hit("api_client_rate:{$client->id}", 60);
    }

    $response = $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping');

    $response->assertStatus(429)
        ->assertJsonPath('errors.0.code', 'RATE_LIMIT_EXCEEDED')
        ->assertHeader('Retry-After');
});

it('guarantees mutual auth isolation between sanctum and api client keys', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test-token')->plainTextToken;

    $clientResult = ApiClientService::createClient([
        'name' => 'Agent Isolated',
        'scopes' => ['catalog:read'],
    ]);
    $apiKey = $clientResult['key'];

    // 1. Sanctum token cannot access agent routes
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');

    // 2. API client key cannot access Sanctum routes
    $this->withHeader('Authorization', "Bearer {$apiKey}")
        ->getJson('/api/v1/auth/me')
        ->assertStatus(401);
});

it('returns 503 integrations_disabled when kill switch is off', function () {
    $result = ApiClientService::createClient([
        'name' => 'Kill Switch Agent',
        'scopes' => ['catalog:read'],
    ]);
    $key = $result['key'];

    SettingService::set('integrations.enabled', false);

    $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(503)
        ->assertJsonPath('errors.0.code', 'INTEGRATIONS_DISABLED');
});
