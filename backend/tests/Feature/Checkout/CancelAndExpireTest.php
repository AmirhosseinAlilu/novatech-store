<?php

use App\Enums\OrderStatus;
use App\Events\OrderCancelled;
use App\Events\OrderExpired;
use App\Models\CouponUsage;
use App\Models\Orders\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * An order placed by its owner, awaiting payment.
 *
 * @return array{User, Order, ProductVariant}
 */
function orderAwaitingPayment(bool $withCoupon = false): array
{
    checkoutWorld();
    $user = User::factory()->create();
    test()->actingAs($user, 'web');

    [$product, $variant] = checkoutBuyable(1_000_000, 10);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $address = checkoutAddress($user);

    $summaryData = ['address_id' => $address->id, 'shipping_method_code' => 'std'];
    if ($withCoupon) {
        $summaryData['coupon_code'] = 'OFF10';
    }
    $expected = test()->postJson('/api/v1/checkout/summary', $summaryData)->json('data.grand_total');

    test()->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected, $withCoupon ? 'OFF10' : null),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    return [$user, Order::first(), $variant];
}

// —— cancel ————————————————————————————————————————————————————————

it('lets the owner cancel an awaiting order', function () {
    [$user, $order, $variant] = orderAwaitingPayment();

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNoContent();

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->cancelled_at)->not->toBeNull()
        ->and($order->cancellation_reason)->toBe('user_cancelled')
        ->and($variant->refresh()->reserved)->toBe(0);
});

it('releases the coupon usage on cancel', function () {
    [$user, $order] = orderAwaitingPayment(withCoupon: true);

    expect(CouponUsage::where('order_id', $order->id)->whereNull('released_at')->count())->toBe(1);

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNoContent();

    expect(CouponUsage::where('order_id', $order->id)->whereNull('released_at')->count())->toBe(0);
});

it('marks the pending payment cancelled on cancel', function () {
    [$user, $order] = orderAwaitingPayment();

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNoContent();

    expect($order->payments()->where('status', 'cancelled')->count())->toBe(1);
});

it('fires OrderCancelled', function () {
    Event::fake([OrderCancelled::class]);
    [$user, $order] = orderAwaitingPayment();

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNoContent();

    Event::assertDispatched(OrderCancelled::class);
});

it('refuses a stranger’s cancel', function () {
    [$user, $order] = orderAwaitingPayment();
    $this->forgetGuards();
    $this->actingAs(User::factory()->create(), 'web');

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNotFound();

    expect($order->refresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('refuses to cancel an already paid order', function () {
    [$user, $order] = orderAwaitingPayment();
    $order->update(['status' => 'paid', 'paid_at' => now()]);

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertUnprocessable();
});

// —— expire ————————————————————————————————————————————————————————

it('expires an unpaid order whose window closed', function () {
    [$user, $order, $variant] = orderAwaitingPayment();
    $order->update(['expires_at' => now()->subMinute()]);

    $this->artisan('orders:expire-unpaid')->assertSuccessful();

    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->cancellation_reason)->toBe('expired')
        ->and($variant->refresh()->reserved)->toBe(0);
});

it('leaves a live order alone', function () {
    [$user, $order] = orderAwaitingPayment();
    $order->update(['expires_at' => now()->addMinutes(20)]);

    $this->artisan('orders:expire-unpaid')->assertSuccessful();

    expect($order->refresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('fires OrderExpired alongside the cancel', function () {
    Event::fake();
    [$user, $order] = orderAwaitingPayment();
    $order->update(['expires_at' => now()->subMinute()]);

    $this->artisan('orders:expire-unpaid')->assertSuccessful();

    Event::assertDispatched(OrderExpired::class);
});

it('never touches a paid order, even an expired one', function () {
    [$user, $order] = orderAwaitingPayment();
    $order->update(['status' => 'paid', 'paid_at' => now(), 'expires_at' => now()->subMinute()]);

    $this->artisan('orders:expire-unpaid')->assertSuccessful();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid);
});

// —— show ———————————————————————————————————————————————————————————

it('shows the owner their order', function () {
    [$user, $order] = orderAwaitingPayment();

    $this->getJson("/api/v1/orders/{$order->number}")
        ->assertOk()
        ->assertJsonPath('data.number', $order->number)
        ->assertJsonPath('data.status', 'awaiting_payment');
});

it('hides a stranger’s order', function () {
    [$user, $order] = orderAwaitingPayment();
    $this->forgetGuards();
    $this->actingAs(User::factory()->create(), 'web');

    $this->getJson("/api/v1/orders/{$order->number}")->assertNotFound();
});

it('guests get 401 on order endpoints', function () {
    [$user, $order] = orderAwaitingPayment();
    $this->forgetGuards();

    $this->getJson("/api/v1/orders/{$order->number}")->assertUnauthorized();
    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertUnauthorized();
});
