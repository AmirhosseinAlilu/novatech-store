<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * A real placed order — built through the checkout pipeline.
 * $status walks the legal transition chain so every target is reachable.
 */
function invoiceableOrder(User $user, string $status = 'awaiting_payment'): Order
{
    checkoutWorld();
    test()->actingAs($user, 'web');

    [$product, $variant] = checkoutBuyable(1_000_000);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $address = checkoutAddress($user);
    $expected = test()->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id, 'shipping_method_code' => 'std',
    ])->json('data.grand_total');

    test()->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    $order = Order::first();
    $transition = app(\App\Actions\Orders\TransitionOrderStatusAction::class);

    $path = [
        'awaiting_payment' => [],
        'paid' => ['paid'],
        'processing' => ['paid', 'processing'],
        'packed' => ['paid', 'processing', 'packed'],
        'shipped' => ['paid', 'processing', 'packed', 'shipped'],
        'delivered' => ['paid', 'processing', 'packed', 'shipped', 'delivered'],
        'refunded' => ['paid', 'refunded'],
        'cancelled' => ['cancelled'],
        'pending' => [],
    ][$status] ?? [];

    foreach ($path as $to) {
        $transition->execute($order, OrderStatus::from($to), 'test', 'system');
    }

    return $order;
}

it('refuses the invoice for an unpaid order', function (string $status) {
    $user = User::factory()->create();
    $order = invoiceableOrder($user, $status);

    $this->getJson("/api/v1/orders/{$order->number}/invoice")
        ->assertStatus(409);
})->with(['pending', 'awaiting_payment', 'cancelled']);

it('serves the invoice for a paid or later order', function (string $status) {
    $user = User::factory()->create();
    $order = invoiceableOrder($user, $status);

    $this->getJson("/api/v1/orders/{$order->number}/invoice")
        ->assertOk()
        ->assertJsonPath('data.invoice_number', 'INV-'.$order->number);
})->with(['paid', 'processing', 'packed', 'shipped', 'delivered', 'refunded']);

it('returns 404 for a stranger’s invoice', function () {
    $user = User::factory()->create();
    $order = invoiceableOrder($user, 'paid');
    $this->forgetGuards();
    $this->actingAs(User::factory()->create(), 'web');

    $this->getJson("/api/v1/orders/{$order->number}/invoice")->assertNotFound();
});

it('keeps the totals invariant', function () {
    $user = User::factory()->create();
    $order = invoiceableOrder($user, 'paid');

    $invoice = $this->getJson("/api/v1/orders/{$order->number}/invoice")->json('data');

    $lineSum = collect($invoice['items'])->sum('line_total');
    expect($lineSum + $invoice['totals']['shipping_total'] - $invoice['totals']['coupon_discount_total'])
        ->toBe($invoice['totals']['grand_total']);
});

it('masks the payment reference', function () {
    $user = User::factory()->create();
    $order = invoiceableOrder($user, 'paid');
    // The payment the success callback would have settled — mark it so the
    // invoice's payment block has a real row to mask.
    $order->payments()->first()->update([
        'status' => 'successful',
        'paid_at' => now(),
        'reference' => 'ABCDEF1234567890ABCDEF1234567890',
    ]);

    $invoice = $this->getJson("/api/v1/orders/{$order->number}/invoice")->json('data');

    expect($invoice['payment']['masked_reference'])->toMatch('/^….{4}$/')
        ->and($invoice['payment']['masked_reference'])->not->toContain('ABCDEF');
});

it('carries the seller block from config', function () {
    config(['shop.seller.name' => 'Test Store', 'shop.seller.phone' => '+15550101']);
    $user = User::factory()->create();
    $order = invoiceableOrder($user, 'paid');

    $this->getJson("/api/v1/orders/{$order->number}/invoice")
        ->assertJsonPath('data.seller.name', 'Test Store')
        ->assertJsonPath('data.seller.phone', '+15550101');
});
