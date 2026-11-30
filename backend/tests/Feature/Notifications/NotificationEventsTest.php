<?php

use App\Enums\OrderStatus;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderExpired;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderShipped;
use App\Events\PaymentFailed;
use App\Listeners\SendOrderCancelledNotification;
use App\Listeners\SendOrderDeliveredNotification;
use App\Listeners\SendOrderPaidNotification;
use App\Listeners\SendOrderPlacedNotification;
use App\Listeners\SendOrderShippedNotification;
use App\Listeners\SendPaymentFailedNotification;
use App\Models\Orders\Order;
use App\Models\User;
use App\Notifications\OrderCancelledNotification;
use App\Notifications\OrderDeliveredNotification;
use App\Notifications\OrderPaidNotification;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\OrderShippedNotification;
use App\Notifications\PaymentFailedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function orderWithUser(): array
{
    $user = User::factory()->create();
    $order = Order::factory()->forUser($user)->create();
    return [$user, $order];
}

/*
 * The events are ShouldDispatchAfterCommit — inside the suite's outer
 * RefreshDatabase transaction a commit never happens, so the listener's
 * queue is never reached. These tests call the listener's handle()
 * directly, which is where the logic actually lives.
 */

it('sends the placed notification', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderPlacedNotification::class)->handle(
        new OrderPlaced($order->id, $order->number, $user->id),
    );

    expect($user->notifications()->where('type', OrderPlacedNotification::class)->count())->toBe(1);
});

it('sends the paid notification', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderPaidNotification::class)->handle(
        new OrderPaid($order->id, $order->number, $user->id, 1),
    );

    expect($user->notifications()->where('type', OrderPaidNotification::class)->count())->toBe(1);
});

it('sends the failed notification', function () {
    [$user, $order] = orderWithUser();

    app(SendPaymentFailedNotification::class)->handle(
        new PaymentFailed($order->id, $order->number, 1, 'failed'),
    );

    expect($user->notifications()->where('type', PaymentFailedNotification::class)->count())->toBe(1);
});

it('sends the cancelled notification on a user cancel', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderCancelledNotification::class)->handle(
        new OrderCancelled($order->id, $order->number, $user->id, 'user_cancelled'),
    );

    expect($user->notifications()->where('type', OrderCancelledNotification::class)->count())->toBe(1);
});

it('sends the cancelled notification on an expiry', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderCancelledNotification::class)->handle(
        new OrderExpired($order->id, $order->number, $user->id),
    );

    expect($user->notifications()->where('type', OrderCancelledNotification::class)->count())->toBe(1);
});

it('sends the shipped notification', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderShippedNotification::class)->handle(
        new OrderShipped($order->id, $order->number, $user->id),
    );

    expect($user->notifications()->where('type', OrderShippedNotification::class)->count())->toBe(1);
});

it('sends the delivered notification', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderDeliveredNotification::class)->handle(
        new OrderDelivered($order->id, $order->number, $user->id),
    );

    expect($user->notifications()->where('type', OrderDeliveredNotification::class)->count())->toBe(1);
});

it('sends nothing when notifications are disabled', function () {
    config(['shop.notifications.enabled' => false]);
    [$user, $order] = orderWithUser();

    app(SendOrderPlacedNotification::class)->handle(new OrderPlaced($order->id, $order->number, $user->id));
    app(SendOrderPaidNotification::class)->handle(new OrderPaid($order->id, $order->number, $user->id, 1));

    expect($user->notifications()->count())->toBe(0);
});

it('does not duplicate a notification on a repeated event', function () {
    [$user, $order] = orderWithUser();

    $notify = fn () => $order->user->notify(new OrderPaidNotification($order));
    $notify();
    $notify();

    expect($user->notifications()->where('type', OrderPaidNotification::class)->count())->toBe(1);
});

it('does not duplicate on a retry after a failed mail send', function () {
    [$user, $order] = orderWithUser();
    $user->update(['email' => '']); // mail channel skipped

    $order->user->notify(new OrderPaidNotification($order));
    $order->user->notify(new OrderPaidNotification($order));

    expect($user->notifications()->where('type', OrderPaidNotification::class)->count())->toBe(1);
});

it('delivers database only for a user without an email', function () {
    [$user, $order] = orderWithUser();
    $user->update(['email' => '']);

    app(SendOrderPaidNotification::class)->handle(
        new OrderPaid($order->id, $order->number, $user->id, 1),
    );

    expect($user->notifications()->where('type', OrderPaidNotification::class)->count())->toBe(1);
});

it('carries a relative order url', function () {
    [$user, $order] = orderWithUser();

    app(SendOrderPaidNotification::class)->handle(
        new OrderPaid($order->id, $order->number, $user->id, 1),
    );

    $n = $user->notifications()->where('type', OrderPaidNotification::class)->first();
    expect($n->data['url'])->toBe('/orders/'.$order->number)
        ->not->toMatch('/^https?:/');
});

// —— transition events —————————————————————————————————————————————

it('dispatches OrderShipped on a shipped transition', function () {
    \Illuminate\Support\Facades\Event::fake([OrderShipped::class]);
    [$user, $order] = orderWithUser();
    $order->update(['status' => 'packed']);

    app(\App\Actions\Orders\TransitionOrderStatusAction::class)
        ->execute($order, OrderStatus::Shipped, 'shipped', 'system');

    \Illuminate\Support\Facades\Event::assertDispatchedOnce(OrderShipped::class);
});

it('dispatches OrderDelivered on a delivered transition', function () {
    \Illuminate\Support\Facades\Event::fake([OrderDelivered::class]);
    [$user, $order] = orderWithUser();
    $order->update(['status' => 'shipped']);

    app(\App\Actions\Orders\TransitionOrderStatusAction::class)
        ->execute($order, OrderStatus::Delivered, 'delivered', 'system');

    \Illuminate\Support\Facades\Event::assertDispatchedOnce(OrderDelivered::class);
});

it('does not dispatch a status event for a non-timeline transition', function () {
    \Illuminate\Support\Facades\Event::fake([OrderShipped::class, OrderDelivered::class]);
    [$user, $order] = orderWithUser();
    $order->update(['status' => 'paid']);

    app(\App\Actions\Orders\TransitionOrderStatusAction::class)
        ->execute($order, OrderStatus::Processing, 'test', 'system');

    \Illuminate\Support\Facades\Event::assertNotDispatched(OrderShipped::class);
    \Illuminate\Support\Facades\Event::assertNotDispatched(OrderDelivered::class);
});

// —— mail rendering ————————————————————————————————————————————————————

it('renders an English LTR email', function () {
    [$user, $order] = orderWithUser();
    $variant = \App\Models\ProductVariant::factory()->forProduct(\App\Models\Product::factory()->active()->create())->create();
    $order->items()->create([
        'product_id' => $variant->product_id,
        'variant_id' => $variant->id,
        'product_name' => 'Sample Test Item',
        'sku' => 'SKU-1',
        'unit_price' => 10_000,
        'original_unit_price' => 10_000,
        'quantity' => 1,
        'line_subtotal' => 10_000,
        'line_total' => 10_000,
    ]);

    $html = (string) view('emails.order-placed', [
        'order' => $order->load('items'),
        'url' => 'http://localhost:5173/orders/'.$order->number,
        'expires_at' => $order->expires_at,
    ]);

    expect($html)->toContain('dir="ltr"')
        ->toContain('lang="en"')
        ->toContain($order->number)
        ->toContain('Your Order Has Been Placed')
        ->not->toContain($order->idempotency_key);
});

it('includes the tracking code in a shipped mail only when present', function () {
    [$user, $order] = orderWithUser();
    $order->shipment()->create(['carrier' => 'UPS Ground', 'tracking_code' => 'TRACK1', 'shipped_at' => now()]);
    $order->load('shipment');

    $with = (string) view('emails.order-shipped', [
        'order' => $order,
        'url' => 'http://localhost:5173/orders/'.$order->number,
        'carrier' => $order->shipment->carrier,
        'tracking_code' => $order->shipment->tracking_code,
    ]);
    expect($with)->toContain('TRACK1')->toContain('Tracking Number:');

    $without = (string) view('emails.order-shipped', [
        'order' => $order,
        'url' => 'http://localhost:5173/orders/'.$order->number,
        'carrier' => null,
        'tracking_code' => null,
    ]);
    expect($without)->not->toContain('Tracking Number:');
});
