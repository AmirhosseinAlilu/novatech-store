<?php

use App\Enums\ApiClientScope;
use App\Services\Integrations\ApiClientService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    SettingService::set('integrations.enabled', true);
});

it('verifies all 7 scopes in strict enum', function () {
    $expected = [
        'catalog:read',
        'orders:lookup',
        'inventory:read',
        'reports:read',
        'reviews:read',
        'drafts:write',
        'notes:write',
    ];

    expect(ApiClientScope::values())->toEqualCanonicalizing($expected);
});

it('allows route access when client possesses required scope', function () {
    $result = ApiClientService::createClient([
        'name' => 'Catalog Reader',
        'scopes' => ['catalog:read', 'orders:lookup'],
    ]);

    $this->withHeader('Authorization', "Bearer {$result['key']}")
        ->getJson('/api/v1/agent/test-scope')
        ->assertOk()
        ->assertJsonPath('data.scoped', true);
});

it('returns 403 insufficient_scope when client lacks required scope', function () {
    $result = ApiClientService::createClient([
        'name' => 'Orders Only Agent',
        'scopes' => ['orders:lookup'],
    ]);

    $this->withHeader('Authorization', "Bearer {$result['key']}")
        ->getJson('/api/v1/agent/test-scope')
        ->assertStatus(403)
        ->assertJsonPath('errors.0.code', 'INSUFFICIENT_SCOPE');
});
