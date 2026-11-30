<?php

use App\Events\OrderPaid;
use App\Jobs\DeliverWebhookJob;
use App\Models\Integrations\WebhookDelivery;
use App\Models\Integrations\WebhookEndpoint;
use App\Models\Orders\Order;
use App\Models\User;
use App\Services\Integrations\WebhookUrlGuard;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    SettingService::set('integrations.enabled', true);
    config(['integrations.webhooks.allowed_private_hosts' => ['localhost', 'example.com']]);
});

it('dispatches outbound webhook deliveries for subscribed endpoints when domain events fire', function () {
    $endpoint1 = WebhookEndpoint::create([
        'name' => 'Paid Orders Endpoint',
        'url' => 'https://example.com/webhooks/orders',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
        'is_active' => true,
    ]);

    $endpoint2 = WebhookEndpoint::create([
        'name' => 'Unsubscribed Endpoint',
        'url' => 'https://example.com/webhooks/other',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.cancelled'],
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'number' => 'ORD-999',
        'status' => 'paid',
        'subtotal' => 1000,
        'shipping_total' => 0,
        'tax_total' => 0,
        'grand_total' => 1000,
    ]);

    app(\App\Listeners\Integrations\DispatchWebhookListener::class)
        ->onOrderPaid(new OrderPaid($order->id, $order->number, $user->id, 1));

    expect(WebhookDelivery::where('endpoint_id', $endpoint1->id)->count())->toBe(1)
        ->and(WebhookDelivery::where('endpoint_id', $endpoint2->id)->count())->toBe(0);

    $delivery = WebhookDelivery::where('endpoint_id', $endpoint1->id)->first();
    expect($delivery->status)->toBe('pending')
        ->and($delivery->event_type)->toBe('order.paid');
});

it('claims and leases due webhook deliveries via dispatch command', function () {
    Queue::fake();

    $endpoint = WebhookEndpoint::create([
        'name' => 'Test Dispatcher',
        'url' => 'https://example.com/webhooks',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
        'is_active' => true,
    ]);

    $delivery = WebhookDelivery::create([
        'endpoint_id' => $endpoint->id,
        'event_id' => 'evt_123',
        'event_type' => 'order.paid',
        'payload' => ['id' => 'evt_123'],
        'status' => 'pending',
        'attempts' => 0,
        'next_attempt_at' => now()->subMinute(),
    ]);

    $this->artisan('webhooks:dispatch-due')
        ->assertSuccessful();

    $delivery->refresh();
    expect($delivery->locked_until)->not->toBeNull()
        ->and($delivery->locked_until->isFuture())->toBeTrue();

    Queue::assertPushed(DeliverWebhookJob::class, 1);
});

it('handles successful 2xx delivery and resets failure counter', function () {
    Http::fake([
        'https://example.com/webhooks' => Http::response(['received' => true], 200),
    ]);

    WebhookUrlGuard::setResolver(fn ($host) => ['93.184.216.34']);

    $endpoint = WebhookEndpoint::create([
        'name' => 'Healthy Endpoint',
        'url' => 'https://example.com/webhooks',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
        'is_active' => true,
        'consecutive_failures' => 3,
    ]);

    $delivery = WebhookDelivery::create([
        'endpoint_id' => $endpoint->id,
        'event_id' => 'evt_123',
        'event_type' => 'order.paid',
        'payload' => ['id' => 'evt_123'],
        'status' => 'pending',
    ]);

    (new DeliverWebhookJob($delivery->id))->handle();

    $delivery->refresh();
    $endpoint->refresh();

    expect($delivery->status)->toBe('delivered')
        ->and($delivery->delivered_at)->not->toBeNull()
        ->and($delivery->last_http_status)->toBe(200)
        ->and($endpoint->consecutive_failures)->toBe(0);
});

it('disables endpoint immediately when response is 410 Gone', function () {
    Http::fake([
        'https://example.com/webhooks' => Http::response(['message' => 'Endpoint decommissioned'], 410),
    ]);

    WebhookUrlGuard::setResolver(fn ($host) => ['93.184.216.34']);

    $endpoint = WebhookEndpoint::create([
        'name' => 'Decommissioned Endpoint',
        'url' => 'https://example.com/webhooks',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
        'is_active' => true,
    ]);

    $delivery = WebhookDelivery::create([
        'endpoint_id' => $endpoint->id,
        'event_id' => 'evt_123',
        'event_type' => 'order.paid',
        'payload' => ['id' => 'evt_123'],
        'status' => 'pending',
    ]);

    (new DeliverWebhookJob($delivery->id))->handle();

    $delivery->refresh();
    $endpoint->refresh();

    expect($delivery->status)->toBe('failed')
        ->and($delivery->last_http_status)->toBe(410)
        ->and($endpoint->is_active)->toBeFalse()
        ->and($endpoint->disabled_at)->not->toBeNull()
        ->and($endpoint->disabled_reason)->toContain('410 Gone');
});

it('prunes delivered and failed webhook deliveries older than 30 days', function () {
    $endpoint = WebhookEndpoint::create([
        'name' => 'Prune Target',
        'url' => 'https://example.com/webhooks',
        'secret' => 'whsec_secret1234567890123456789012',
        'events' => ['order.paid'],
        'is_active' => true,
    ]);

    $oldDelivered = WebhookDelivery::create([
        'endpoint_id' => $endpoint->id,
        'event_id' => 'evt_old',
        'event_type' => 'order.paid',
        'payload' => [],
        'status' => 'delivered',
    ]);
    $oldDelivered->created_at = now()->subDays(35);
    $oldDelivered->save();

    $recentDelivered = WebhookDelivery::create([
        'endpoint_id' => $endpoint->id,
        'event_id' => 'evt_new',
        'event_type' => 'order.paid',
        'payload' => [],
        'status' => 'delivered',
    ]);
    $recentDelivered->created_at = now()->subDays(5);
    $recentDelivered->save();

    $this->artisan('webhooks:prune')
        ->assertSuccessful();

    expect(WebhookDelivery::find($oldDelivered->id))->toBeNull()
        ->and(WebhookDelivery::find($recentDelivered->id))->not->toBeNull();
});
