<?php

use App\Models\AuditLog;
use App\Models\Integrations\ApiClient;
use App\Models\Permission;
use App\Models\User;
use App\Services\Settings\SettingService;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AdminPermissionsSeeder::class);
    SettingService::set('integrations.enabled', true);
});

function makeAdminWithPerms(array $perms = []): User
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
    ]);

    if (! empty($perms)) {
        $pModels = Permission::whereIn('name', $perms)->get();
        $admin->permissions()->sync($pModels);
    }

    return $admin;
}

it('allows admin with integrations.manage to create a client and returns key once', function () {
    $admin = makeAdminWithPerms(['integrations.manage']);

    $response = $this->actingAs($admin)
        ->postJson('/api/v1/admin/integrations/api-clients', [
            'name' => 'Support n8n Client',
            'scopes' => ['catalog:read', 'orders:lookup'],
            'ip_allowlist' => ['192.168.1.100'],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Support n8n Client')
        ->assertJsonPath('data.scopes', ['catalog:read', 'orders:lookup'])
        ->assertJsonStructure(['data' => ['id', 'key', 'key_id', 'scopes', 'ip_allowlist']]);

    $fullKey = $response->json('data.key');
    expect($fullKey)->toStartWith('shk_');

    $clientId = $response->json('data.id');
    $clientInDb = ApiClient::findOrFail($clientId);
    expect($clientInDb->secret_hash)->toHaveLength(64);

    // Audit log recorded
    expect(AuditLog::where('action', 'api_client.create')->where('entity_id', $clientId)->exists())->toBeTrue();

    // GET single client never exposes key or secret_hash
    $getResp = $this->actingAs($admin)->getJson("/api/v1/admin/integrations/api-clients/{$clientId}");
    $getResp->assertOk()
        ->assertJsonMissingPath('data.key')
        ->assertJsonMissingPath('data.secret_hash')
        ->assertJsonMissingPath('data.previous_secret_hash');
});

it('rotates client secret with and without grace period', function () {
    $admin = makeAdminWithPerms(['integrations.manage']);

    // 1. Create client
    $createResp = $this->actingAs($admin)
        ->postJson('/api/v1/admin/integrations/api-clients', [
            'name' => 'Rotatable Client',
            'scopes' => ['catalog:read'],
        ]);

    $oldKey = $createResp->json('data.key');
    $clientId = $createResp->json('data.id');

    // 2. Rotate with grace=true
    $rotateResp = $this->actingAs($admin)
        ->postJson("/api/v1/admin/integrations/api-clients/{$clientId}/rotate", [
            'grace' => true,
        ]);

    $rotateResp->assertOk()
        ->assertJsonStructure(['data' => ['id', 'key']]);

    $newKey = $rotateResp->json('data.key');
    expect($newKey)->not->toBe($oldKey);

    // Both keys work during grace window
    $this->withHeader('Authorization', "Bearer {$oldKey}")
        ->getJson('/api/v1/agent/ping')
        ->assertOk();

    $this->withHeader('Authorization', "Bearer {$newKey}")
        ->getJson('/api/v1/agent/ping')
        ->assertOk();

    // 3. Rotate without grace
    $rotateNoGrace = $this->actingAs($admin)
        ->postJson("/api/v1/admin/integrations/api-clients/{$clientId}/rotate", [
            'grace' => false,
        ]);

    $brandNewKey = $rotateNoGrace->json('data.key');

    // Brand new key works
    $this->withHeader('Authorization', "Bearer {$brandNewKey}")
        ->getJson('/api/v1/agent/ping')
        ->assertOk();

    // Old key immediately fails
    $this->withHeader('Authorization', "Bearer {$oldKey}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401);
});

it('revokes client and keeps audit history', function () {
    $admin = makeAdminWithPerms(['integrations.manage']);

    $createResp = $this->actingAs($admin)
        ->postJson('/api/v1/admin/integrations/api-clients', [
            'name' => 'To Revoke',
            'scopes' => ['catalog:read'],
        ]);

    $key = $createResp->json('data.key');
    $clientId = $createResp->json('data.id');

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/integrations/api-clients/{$clientId}")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    // Key now rejected
    $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/v1/agent/ping')
        ->assertStatus(401)
        ->assertJsonPath('errors.0.code', 'CLIENT_INACTIVE');

    expect(ApiClient::find($clientId))->not->toBeNull()
        ->and(AuditLog::where('action', 'api_client.revoke')->where('entity_id', $clientId)->exists())->toBeTrue();
});

it('manages kill switch state with audit logging', function () {
    $admin = makeAdminWithPerms(['integrations.manage']);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/integrations/settings')
        ->assertOk()
        ->assertJsonPath('data.enabled', true);

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/integrations/settings', ['enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.enabled', false);

    expect(SettingService::isIntegrationsEnabled())->toBeFalse()
        ->and(AuditLog::where('action', 'integrations.kill_switch')->exists())->toBeTrue();
});

it('rejects non-admin and staff without integrations.manage permission', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $this->actingAs($customer)
        ->getJson('/api/v1/admin/integrations/api-clients')
        ->assertStatus(403);

    $support = User::factory()->create(['role' => 'support', 'is_active' => true]);
    $this->actingAs($support)
        ->getJson('/api/v1/admin/integrations/api-clients')
        ->assertStatus(403);
});
