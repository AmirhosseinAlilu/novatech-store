<?php

use App\Enums\ApiClientScope;
use App\Models\AuditLog;
use App\Models\Integrations\ApiClient;
use App\Models\Orders\Order;
use App\Models\Orders\OrderNote;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(\App\Services\Settings\SettingService::class)->set('integrations.enabled', true);
});

it('allows agent to attach internal note to order with client attribution and audit logging', function () {
    $client = ApiClient::factory()->create([
        'name' => 'Smart Fulfillment Assistant',
        'scopes' => [ApiClientScope::NotesWrite->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $order = Order::factory()->create([
        'number' => 'ORD-554433',
        'status' => 'processing',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson("/api/v1/agent/orders/{$order->id}/notes", [
            'note' => 'Packaging completed at central warehouse and ready for carrier pickup.',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.note.author', 'agent:Smart Fulfillment Assistant')
        ->assertJsonPath('data.note.order_number', 'ORD-554433');

    // Verify database record
    $note = OrderNote::where('order_id', $order->id)->first();
    expect($note)->not->toBeNull()
        ->and($note->author_name)->toBe('agent:Smart Fulfillment Assistant')
        ->and($note->client_id)->toBe($client->id)
        ->and($note->user_id)->toBeNull();

    // Verify order status unchanged
    $order->refresh();
    expect($order->status->value)->toBe('processing');

    // Verify audit log record
    $audit = AuditLog::where('action', 'order.agent_note')
        ->where('entity_id', $order->id)
        ->first();
    expect($audit)->not->toBeNull()
        ->and($audit->metadata['client_name'])->toBe('Smart Fulfillment Assistant');
});

it('rejects order note exceeding 1000 characters', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::NotesWrite->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $order = Order::factory()->create();

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson("/api/v1/agent/orders/{$order->id}/notes", [
            'note' => str_repeat('a', 1001),
        ]);

    $response->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'note');
});

it('rejects order note without notes:write scope', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::CatalogRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $order = Order::factory()->create();

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson("/api/v1/agent/orders/{$order->id}/notes", [
            'note' => 'Sample internal note',
        ]);

    $response->assertForbidden();
});
