<?php

namespace Tests\Feature\Invariants;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * CF-03, CF-08, CF-09: Idempotency & Replay Invariant Tests
 *
 * Invariant: Replaying a mutation with the same idempotency key must not execute the side-effect twice.
 * Invariant: Replaying payment callback must not duplicate stock commits or order events.
 */
describe('CF-09 & CF-08: Idempotency & Replay Invariants', function () {
    it('returns the same order on replayed place order request without double-allocating stock', function () {
        checkoutWorld();
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        [$product, $variant] = checkoutBuyable(1_000_000);
        $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
        $address = checkoutAddress($user);

        $summary = $this->postJson('/api/v1/checkout/summary', [
            'address_id' => $address->id,
            'shipping_method_code' => 'std',
        ])->json('data');

        $payload = orderPayload($address, $summary['grand_total']);
        $idempotencyKey = (string) Str::uuid();

        // Initial request -> 201 Created
        $first = $this->postJson('/api/v1/checkout/orders', $payload, [
            'Idempotency-Key' => $idempotencyKey,
        ]);
        $first->assertCreated();
        $orderId = $first->json('data.id');
        $orderNumber = $first->json('data.number');

        $variant->refresh();
        expect($variant->reserved)->toBe(1)
            ->and($variant->stock)->toBe(10);

        // Replay request with exact same Idempotency-Key -> 200 OK + header Idempotent-Replayed
        $second = $this->postJson('/api/v1/checkout/orders', $payload, [
            'Idempotency-Key' => $idempotencyKey,
        ]);
        $second->assertOk();
        expect($second->headers->get('Idempotent-Replayed'))->toBe('true')
            ->and($second->json('data.id'))->toBe($orderId)
            ->and($second->json('data.number'))->toBe($orderNumber);

        // Verify no duplicate order or stock allocation occurred
        expect(Order::where('user_id', $user->id)->count())->toBe(1);
        $variant->refresh();
        expect($variant->reserved)->toBe(1)
            ->and($variant->stock)->toBe(10);
    });

    it('treats duplicate payment callback as a harmless idempotent replay', function () {
        Event::fake([OrderPaid::class]);

        [$user, $order] = placedOrder();
        $variant = $order->items->first()->variant;
        $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
        $payment = Payment::find($pay['id']);

        $callbackUrl = "/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount={$order->grand_total}&authority={$payment->gateway_reference}";

        // First callback
        $res1 = $this->get($callbackUrl);
        $res1->assertRedirect();
        expect($res1->headers->get('Location'))->toContain('payment=success');

        expect($order->refresh()->status)->toBe(OrderStatus::Paid)
            ->and($payment->refresh()->status)->toBe(PaymentStatus::Successful);
        $variant->refresh();
        expect($variant->stock)->toBe(9)
            ->and($variant->reserved)->toBe(0);

        Event::assertDispatched(OrderPaid::class, 1);

        // Second identical callback (replay)
        $res2 = $this->get($callbackUrl);
        $res2->assertRedirect();
        expect($res2->headers->get('Location'))->toContain('payment=success');

        // Verify stock is not decremented twice, order remains paid, no duplicate event
        $variant->refresh();
        expect($variant->stock)->toBe(9)
            ->and($variant->reserved)->toBe(0);
        Event::assertDispatched(OrderPaid::class, 1);
    });
});
