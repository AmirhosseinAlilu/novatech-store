<?php

use App\Models\AuditLog;
use App\Models\Integrations\WebhookDelivery;
use App\Models\Integrations\WebhookEndpoint;
use App\Models\Permission;
use App\Models\User;
use App\Services\Integrations\WebhookUrlGuard;
use App\Services\Settings\SettingService;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AdminPermissionsSeeder::class);
    SettingService::set('integrations.enabled', true);
    config(['integrations.webhooks.allowed_private_hosts' => ['localhost', 'example.com']]);
});

function makeAdminWithWebhookPerms(): User
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
    ]);

    $pModels = Permission::whereIn('name', ['integrations.manage'])->get();
    $admin->permissions()->sync($pModels);

    return $admin;
}

it('creates a webhook endpoint and reveals secret once', function () {
    $admin = makeAdminWithWebhookPerms();

    WebhookUrlGuard::setResolver(fn ($host) => ['93.184.216.34']);

    $response = $this->actingAs($admin)
        ->postJson('/api/v1/admin/integrations/webhook-endpoints', [
            'name' => 'Slack Order Notifications',
            'url' => 'https://example.com/slack/webhook',
            'events' => ['order.placed', 'order.paid'],
            'include_contact' => false,
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Slack Order Notifications')
        ->assertJsonPath('data.events', ['order.placed', 'order.paid'])
        ->assertJsonStructure(['data' => ['id', 'name', 'url', 'secret', 'events']]);

    $secret = $response->json('data.secret');
    expect($secret)->toStartWith('whsec_');

    $endpointId = $response->json('data.id');

    // Audit log recorded
    expect(AuditLog::where('action', 'webhook_endpoint.create')->where('entity_id', $endpointId)->exists())->toBeTrue();

    // GET endpoint detail never reveals secret
    $getResp = $this->actingAs($admin)
        ->getJson("/api/v1/admin/integrations/webhook-endpoints/{$endpointId}");

    $getResp->assertOk()
        ->assertJsonMissingPath('data.secret')
        ->assertJsonMissingPath('data.previous_secret');
});

it('rotates endpoint secret with grace period', function () {
    $admin = makeAdminWithWebhookPerms();
    WebhookUrlGuard::setResolver(fn ($host) => ['93.184.216.34']);

    $endpoint = WebhookEndpoint::create([
        'name' => 'Rotate Me',
        'url' => 'https://example.com/webhook',
        'secret' => 'whsec_initial123456789012345678901',
        'events' => ['order.paid'],
    ]);

    $response = $this->actingAs($admin)
        ->postJson("/api/v1/admin/integrations/webhook-endpoints/{$endpoint->id}/rotate-secret", [
            'grace' => true,
        ]);

    $response->assertOk()
        ->assertJsonStructure(['data' => ['id', 'secret']]);

    $newSecret = $response->json('data.secret');
    expect($newSecret)->toStartWith('whsec_')
        ->and($newSecret)->not->toBe('whsec_initial123456789012345678901');

    $endpoint->refresh();
    expect($endpoint->previous_secret)->toBe('whsec_initial123456789012345678901')
        ->and($endpoint->previous_secret_expires_at->isFuture())->toBeTrue();
});

it('executes synchronous test ping to webhook endpoint', function () {
    $admin = makeAdminWithWebhookPerms();
    WebhookUrlGuard::setResolver(fn ($host) => ['93.184.216.34']);

    Http::fake([
        'https://example.com/webhook' => Http::response(['ack' => true], 200),
    ]);

    $endpoint = WebhookEndpoint::create([
        'name' => 'Ping Target',
        'url' => 'https://example.com/webhook',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
    ]);

    $response = $this->actingAs($admin)
        ->postJson("/api/v1/admin/integrations/webhook-endpoints/{$endpoint->id}/test");

    $response->assertOk()
        ->assertJsonPath('data.success', true)
        ->assertJsonPath('data.http_status', 200)
        ->assertJsonStructure(['data' => ['duration_ms', 'http_status', 'success']]);
});

it('resends delivery with identical event_id and origin manual', function () {
    $admin = makeAdminWithWebhookPerms();

    $endpoint = WebhookEndpoint::create([
        'name' => 'Resend Target',
        'url' => 'https://example.com/webhook',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
    ]);

    $delivery = WebhookDelivery::create([
        'endpoint_id' => $endpoint->id,
        'event_id' => 'evt_fixed_uuid_123',
        'event_type' => 'order.paid',
        'payload' => ['id' => 'evt_fixed_uuid_123'],
        'status' => 'failed',
        'origin' => 'auto',
    ]);

    $response = $this->actingAs($admin)
        ->postJson("/api/v1/admin/integrations/webhook-deliveries/{$delivery->id}/resend");

    $response->assertCreated()
        ->assertJsonPath('data.event_id', 'evt_fixed_uuid_123')
        ->assertJsonPath('data.origin', 'manual')
        ->assertJsonPath('data.status', 'pending');

    expect(WebhookDelivery::where('event_id', 'evt_fixed_uuid_123')->count())->toBe(2)
        ->and(AuditLog::where('action', 'webhook_delivery.resend')->exists())->toBeTrue();
});
