<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// —— initiate ——————————————————————————————————————————————————————

it('starts a payment and returns the redirect', function () {
    [$user, $order] = placedOrder();

    $response = $this->postJson("/api/v1/orders/{$order->number}/pay");

    $response->assertOk()
        ->assertJsonPath('data.payment.amount', $order->grand_total)
        ->assertJsonPath('data.redirect.method', 'GET');

    expect($response->json('data.redirect.url'))->toContain('/payment/mock/');
});

it('reuses a live pending attempt rather than forking a second', function () {
    [$user, $order] = placedOrder();

    $first = $this->postJson("/api/v1/orders/{$order->number}/pay")->assertOk();
    $second = $this->postJson("/api/v1/orders/{$order->number}/pay")->assertOk();

    expect($first->json('data.payment.id'))->toBe($second->json('data.payment.id'))
        ->and(Payment::where('order_id', $order->id)->count())->toBe(1);
});

it('refuses to pay another user’s order', function () {
    [$user, $order] = placedOrder();
    $this->forgetGuards();
    $this->actingAs(User::factory()->create(), 'web');

    $this->postJson("/api/v1/orders/{$order->number}/pay")->assertNotFound();
});

it('refuses to pay an order whose window closed', function () {
    [$user, $order] = placedOrder();
    $order->update(['expires_at' => now()->subMinute()]);

    $this->postJson("/api/v1/orders/{$order->number}/pay")->assertUnprocessable();
});

// —— the callback ———————————————————————————————————————————————————

it('marks the order paid on a successful callback', function () {
    [$user, $order] = placedOrder();
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $response = $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount={$order->grand_total}&authority={$payment->gateway_reference}");

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain("/checkout/result/{$order->number}")
        ->toContain('payment=success');

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Successful);
});

it('commits the reserved stock on success', function () {
    [$user, $order] = placedOrder();
    $variant = $order->items->first()->variant;
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount={$order->grand_total}&authority={$payment->gateway_reference}");

    $variant->refresh();
    expect($variant->stock)->toBe(9)
        ->and($variant->reserved)->toBe(0);
});

it('treats a duplicate callback as a no-op', function () {
    [$user, $order] = placedOrder();
    $variant = $order->items->first()->variant;
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $url = "/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount={$order->grand_total}&authority={$payment->gateway_reference}";
    $this->get($url)->assertRedirect();
    $this->get($url)->assertRedirect();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($variant->refresh()->stock)->toBe(9)
        ->and($order->payments()->where('status', 'successful')->count())->toBe(1);
});

it('keeps the order payable after a failed callback', function () {
    [$user, $order] = placedOrder();
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=failed&amount={$order->grand_total}");

    expect($order->refresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->isPayable())->toBeTrue()
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Failed);
});

it('lets a failed payment be retried', function () {
    [$user, $order] = placedOrder();
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=failed&amount={$order->grand_total}");

    $retry = $this->postJson("/api/v1/orders/{$order->number}/pay")->assertOk();
    expect($retry->json('data.payment.id'))->not->toBe($payment->id);
});

it('fails the payment on an amount mismatch and logs critical', function () {
    [$user, $order] = placedOrder();
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    // Mock the 'shop' channel specifically — a full Log::spy() would make
    // Log::channel() return null inside the callback's transaction and kill
    // the write path rather than observe it.
    $logger = Mockery::mock(\Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('critical')->once()
        ->with('payment amount mismatch', Mockery::type('array'));
    \Illuminate\Support\Facades\Log::shouldReceive('channel')->with('shop')->andReturn($logger);
    \Illuminate\Support\Facades\Log::shouldReceive('channel')->byDefault()->andReturn(Mockery::spy(\Psr\Log\LoggerInterface::class));
    \Illuminate\Support\Facades\Log::shouldReceive('error', 'warning', 'info', 'debug', 'withContext', 'withoutContext')->byDefault();

    $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount=1&authority={$payment->gateway_reference}");

    expect($payment->refresh()->status)->toBe(PaymentStatus::Failed)
        ->and($order->refresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

it('redirects an unknown reference to a failure result', function () {
    $response = $this->get('/api/v1/payments/mock/callback?ref=does-not-exist&status=success');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('payment=failed');
});

it('recovers a late success by re-reserving and committing', function () {
    [$user, $order] = placedOrder();
    $variant = $order->items->first()->variant;
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    // Cancel after initiating — the window elapsed, but the customer had
    // already paid at the bank.
    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNoContent();
    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled);

    $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount={$order->grand_total}&authority={$payment->gateway_reference}");

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->histories->last()->note)->toBe('late_payment')
        ->and($payment->refresh()->requires_refund)->toBeFalse();
});

it('flags requires_refund when a late success cannot re-reserve', function () {
    [$user, $order] = placedOrder();
    $variant = $order->items->first()->variant;
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertNoContent();
    // Somebody else took the stock in the meantime.
    $variant->update(['stock' => 0, 'reserved' => 0]);

    $logger = Mockery::mock(\Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('critical')->once()
        ->with('late successful payment, requires refund', Mockery::type('array'));
    \Illuminate\Support\Facades\Log::shouldReceive('channel')->with('shop')->andReturn($logger);
    \Illuminate\Support\Facades\Log::shouldReceive('channel')->byDefault()->andReturn(Mockery::spy(\Psr\Log\LoggerInterface::class));
    \Illuminate\Support\Facades\Log::shouldReceive('error', 'warning', 'info', 'debug', 'withContext', 'withoutContext')->byDefault();

    $this->get("/api/v1/payments/mock/callback?ref={$payment->reference}&status=success&amount={$order->grand_total}&authority={$payment->gateway_reference}");

    $payment->refresh();
    expect($payment->requires_refund)->toBeTrue()
        ->and($payment->status)->toBe(PaymentStatus::Successful)
        ->and($order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

// —— the mock gateway itself ————————————————————————————————————————

it('serves the mock payment page in non-production', function () {
    [$user, $order] = placedOrder();
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    $this->get("/api/v1/payments/mock/{$payment->gateway_reference}")
        ->assertOk()
        ->assertJsonPath('data.amount', $order->grand_total)
        ->assertJsonPath('data.order_number', $order->number);
});

it('refuses the mock gateway in production', function () {
    // Set everything up while the app still thinks it is testing — the
    // mock can initiate — then flip the environment to prove the mock
    // page and the gateway itself refuse to exist once it counts.
    [$user, $order] = placedOrder();
    $pay = $this->postJson("/api/v1/orders/{$order->number}/pay")->json('data.payment');
    $payment = Payment::find($pay['id']);

    config(['app.env' => 'production', 'shop.demo_mode' => false]);
    $this->app->detectEnvironment(fn () => 'production');
    try {
        $this->get("/api/v1/payments/mock/{$payment->gateway_reference}")->assertNotFound();
    } finally {
        $this->app->detectEnvironment(fn () => 'testing');
    }
});

it('answers 404 for an unknown mock authority', function () {
    $this->get('/api/v1/payments/mock/nonexistent')->assertNotFound();
});
