<?php

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\Coupon;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\ShippingMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * A real placed order — built through the checkout pipeline so snapshots,
 * history rows and inventory are all written the way a real order would.
 */
function placedOrderFor(User $user, int $price = 1_000_000): array
{
    checkoutWorld();
    test()->actingAs($user, 'web');

    [$product, $variant] = checkoutBuyable($price);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $address = checkoutAddress($user);
    $expected = test()->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id, 'shipping_method_code' => 'std',
    ])->json('data.grand_total');

    test()->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    return [$user, Order::first(), $variant, $address];
}

it('shows the caller their own order', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertOk()
        ->assertJsonPath('data.number', $order->number)
        ->assertJsonPath('data.status', 'awaiting_payment')
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.payment.status', 'pending')
        ->assertJsonPath('data.can_cancel', true);
});

it('returns 404 for a stranger’s order', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());
    $this->forgetGuards();
    $this->actingAs(User::factory()->create(), 'web');

    $this->getJson("/api/v1/orders/{$order->number}")->assertNotFound();
});

it('keeps the address snapshot after the address is edited', function () {
    [$user, $order, $variant, $address] = placedOrderFor(User::factory()->create());
    $originalName = $address->recipient_name;
    $address->update(['recipient_name' => 'Changed Name', 'address_line' => 'Completely Different Address']);

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertOk()
        ->assertJsonPath('data.address.recipient_name', $originalName);
});

it('keeps the item snapshot after the product is edited', function () {
    [$user, $order, $variant] = placedOrderFor(User::factory()->create());
    $name = $variant->product->name;
    $price = $variant->price_cents;
    $variant->product->update(['name' => 'Completely Different Product']);
    $variant->update(['price_cents' => 999_999]);

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertOk()
        ->assertJsonPath('data.items.0.product_name', $name)
        ->assertJsonPath('data.items.0.unit_price', $price);
});

it('returns product_slug only for a live published product', function () {
    [$user, $order, $variant] = placedOrderFor(User::factory()->create());

    $response = $this->getJson("/api/v1/orders/{$order->number}");
    $response->assertOk();
    expect($response->json('data.items.0.product_slug'))->toBe($variant->product->slug);

    $variant->product->update(['status' => 'draft']);
    $response = $this->getJson("/api/v1/orders/{$order->number}");
    expect($response->json('data.items.0.product_slug'))->toBeNull();
});

it('exposes the timeline as whitelisted steps only', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());

    $response = $this->getJson("/api/v1/orders/{$order->number}");

    $response->assertOk();
    $timeline = $response->json('data.timeline');
    expect(collect($timeline)->pluck('code'))->toContain('placed')
        ->toContain('awaiting_payment');

    // No internal detail — actor ids, meta, raw notes are not the timeline's
    // business.
    $response->assertJsonMissingPath('data.timeline.0.actor_id');
    $response->assertJsonMissingPath('data.timeline.0.meta');
    $response->assertJsonMissingPath('data.timeline.0.note');
});

it('exposes the payment summary without secrets', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());

    $response = $this->getJson("/api/v1/orders/{$order->number}");
    $response->assertOk();

    $payment = $response->json('data.payment');
    expect($payment)->not->toHaveKeys(['reference', 'gateway_reference']);
    expect($payment['status'])->toBe('pending');
    expect($payment['amount'])->toBe($order->grand_total);
});

it('exposes meta.server_time for the client countdown', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertOk()
        ->assertJsonStructure(['meta' => ['server_time']]);
});

it('shows the shipment once shipped', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());
    $order->shipment()->create([
        'carrier' => 'UPS Ground',
        'tracking_code' => 'TRACK123',
        'shipped_at' => now()->subDay(),
    ]);

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertOk()
        ->assertJsonPath('data.shipment.carrier', 'UPS Ground')
        ->assertJsonPath('data.shipment.tracking_code', 'TRACK123');
});

it('shows invoice_available only when the order is paid or later', function () {
    [$user, $order] = placedOrderFor(User::factory()->create());

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertJsonPath('data.invoice_available', false);

    // Transition awaiting_payment → paid via the real action so paid_at and
    // history are stamped correctly.
    app(\App\Actions\Orders\TransitionOrderStatusAction::class)
        ->execute($order, OrderStatus::Paid, 'paid', 'system');

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertJsonPath('data.invoice_available', true);
});
