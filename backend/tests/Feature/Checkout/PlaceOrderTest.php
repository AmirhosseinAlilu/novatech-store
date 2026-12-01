<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPlaced;
use App\Models\Address;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\InventoryTransaction;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * A customer signed in, with a cart holding one line and an address ready.
 *
 * @return array{User, Address, ProductVariant, int}
 */
function checkoutReadyUser(int $price = 1_000_000, int $stock = 10, int $qty = 1): array
{
    checkoutWorld();
    $user = User::factory()->create();
    test()->actingAs($user, 'web');

    [$product, $variant] = checkoutBuyable($price, $stock);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => $qty])->assertCreated();

    $address = checkoutAddress($user);

    // What the server itself says this order costs — the expected_total the
    // honest client would send.
    $summary = test()->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id,
        'shipping_method_code' => 'std',
    ])->assertOk();

    return [$user, $address, $variant, $summary->json('data.grand_total')];
}

// —— happy path ————————————————————————————————————————————————————

it('creates an order from the server cart', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser(1_000_000, 10, 2);

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    );

    $response->assertCreated()
        ->assertJsonPath('data.status', 'awaiting_payment')
        ->assertJsonPath('data.grand_total', $expected)
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.items.0.unit_price', 1_000_000);

    $order = Order::first();
    expect($order->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->items)->toHaveCount(1)
        ->and($order->payments)->toHaveCount(1)
        ->and($order->histories)->toHaveCount(1)
        ->and($variant->refresh()->reserved)->toBe(2)
        ->and($user->cart()->first()->items()->count())->toBe(0);
});

it('snapshots the address onto the order', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    $order = Order::first();
    expect($order->address_recipient_name)->toBe($address->recipient_name)
        ->and($order->address_province)->toBe('California')
        ->and($order->address_line)->toBe($address->address_line);
});

it('keeps the snapshot when the address is later edited', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    $address->update(['recipient_name' => 'Changed Recipient', 'address_line' => '742 Evergreen Terrace, Suite 2']);

    expect(Order::first()->address_recipient_name)->toBe('Test Recipient');
});

it('fires OrderPlaced once the order exists', function () {
    Event::fake([OrderPlaced::class]);
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    Event::assertDispatched(OrderPlaced::class);
});

it('writes a pending payment attempt with the order total', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    $payment = Payment::first();
    expect($payment->amount)->toBe($expected)
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->reference)->toHaveLength(32);
});

it('records the coupon usage against the order', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    $summary = $this->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id,
        'shipping_method_code' => 'std',
        'coupon_code' => 'OFF10',
    ])->assertOk();

    $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $summary->json('data.grand_total'), 'OFF10'),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    $order = Order::first();
    expect($order->coupon_code)->toBe('OFF10')
        ->and($order->coupon_discount_total)->toBe(10_000)
        ->and(CouponUsage::where('order_id', $order->id)->whereNull('released_at')->count())->toBe(1);
});

// —— idempotency ———————————————————————————————————————————————————

it('returns the same order for a retried request', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();
    $key = (string) Str::uuid();
    $payload = orderPayload($address, $expected);

    $first = $this->postJson('/api/v1/checkout/orders', $payload, ['Idempotency-Key' => $key]);
    $second = $this->postJson('/api/v1/checkout/orders', $payload, ['Idempotency-Key' => $key]);

    $first->assertCreated();
    $second->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(Order::count())->toBe(1);
});

it('answers 422 when the same key carries a different payload', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();
    $key = (string) Str::uuid();

    $this->postJson('/api/v1/checkout/orders', orderPayload($address, $expected), ['Idempotency-Key' => $key])
        ->assertCreated();

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected + 1),
        ['Idempotency-Key' => $key],
    )->assertUnprocessable();
    expectError($response, 'idempotency_key', 'idempotency_key_reused');
});

it('requires the Idempotency-Key header', function () {
    [$user, $address] = checkoutReadyUser();

    $this->postJson('/api/v1/checkout/orders', orderPayload($address, 1))
        ->assertUnprocessable();
});

// —— validation failures ———————————————————————————————————————————

it('refuses an order on an empty cart', function () {
    checkoutWorld();
    $user = User::factory()->create();
    $this->actingAs($user, 'web');
    $address = checkoutAddress($user);

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, 0),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'cart', 'cart_empty');
});

it('refuses a mismatched expected_total', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected - 1),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'expected_total', 'totals_changed');

    expect(Order::count())->toBe(0);
});

it('refuses more stock than the variant has', function () {
    checkoutWorld();
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    [$product, $variant] = checkoutBuyable(1_000_000, 10);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])->assertCreated();

    $address = checkoutAddress($user);
    $expected = $this->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id, 'shipping_method_code' => 'std',
    ])->json('data.grand_total');

    // Bump the cart line past stock straight in the DB — the cart endpoint
    // itself clamps to available, so the race has to be staged directly.
    $user->cart()->first()->items()->update(['quantity' => 20]);

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'cart', 'cart_has_issues');

    expect(Order::count())->toBe(0)
        ->and($variant->refresh()->reserved)->toBe(0);
});

it('refuses a coupon that cannot apply', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();
    Coupon::create([
        'code' => 'EXPIRED', 'type' => Coupon::TYPE_FIXED, 'value' => 10_000,
        'expires_at' => now()->subDay(), 'is_active' => true,
    ]);

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected, 'EXPIRED'),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'coupon_code', 'coupon_expired');
});

it('refuses an address that is not the user’s', function () {
    checkoutWorld();
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $this->actingAs($stranger, 'web');

    [$product, $variant] = checkoutBuyable();
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
    $foreignAddress = checkoutAddress($owner);

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($foreignAddress, 1_050_000),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'address_id', 'address_required');
});

it('refuses a shipping method that does not serve the address province', function () {
    [$user, $address, $variant, $expected] = checkoutReadyUser();
    // courier-local is restricted to California; address is in California so move it.
    $newYork = Province::where('slug', 'new-york')->first();
    $nycCity = City::where('province_id', $newYork->id)->first();
    $address->update(['province_id' => $newYork->id, 'city_id' => $nycCity->id]);

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected, null, 'courier-local'),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'shipping_method_code', 'shipping_method_unavailable');
});

it('refuses when the user already has too many open orders', function () {
    config(['shop.checkout.max_open_orders_per_user' => 1]);
    [$user, $address, $variant, $expected] = checkoutReadyUser();

    Order::factory()->forUser($user)->awaitingPayment()->create();

    $response = $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();
    expectError($response, 'order', 'too_many_open_orders');
});

// —— rollback integrity ————————————————————————————————————————————

it('leaves nothing behind when a line’s stock ran out', function () {
    checkoutWorld();
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    [$p1, $v1] = checkoutBuyable(1_000_000, 5);
    [$p2, $v2] = checkoutBuyable(1_000_000, 5);

    $this->postJson('/api/v1/cart/items', ['variant_id' => $v1->id, 'quantity' => 1]);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $v2->id, 'quantity' => 1]);

    $address = checkoutAddress($user);
    $expected = $this->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id, 'shipping_method_code' => 'std',
    ])->json('data.grand_total');

    // The second variant empties between summary and order — the classic
    // last-unit race.
    $v2->update(['stock' => 0]);

    $this->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertUnprocessable();

    expect(Order::count())->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0)
        ->and($v1->refresh()->reserved)->toBe(0);
});
