<?php

namespace Tests\Feature\Returns;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RefundType;
use App\Events\OrderRefunded;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\Returns\Refund;
use App\Models\Returns\ReturnRequest;
use App\Models\User;
use App\Services\Returns\RefundLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->order = Order::factory()->create([
        'user_id' => $this->user->id,
        'status' => OrderStatus::Delivered,
        'grand_total' => 100_000,
        'refunded_total' => 0,
    ]);

    $this->payment = Payment::factory()->successful()->create([
        'order_id' => $this->order->id,
        'amount' => 100_000,
        'refunded_total' => 0,
    ]);
});

it('reserves a refund inside payment limits and locks ledger', function () {
    $ledger = app(RefundLedger::class);

    $refund = $ledger->reserve(
        order: $this->order,
        payment: $this->payment,
        amount: 40_000,
        type: RefundType::Return,
        reasonCode: 'defective',
        note: 'Customer return approved',
    );

    expect($refund)->toBeInstanceOf(Refund::class)
        ->and($refund->amount)->toBe(40_000)
        ->and($refund->status)->toBe(RefundStatus::Pending)
        ->and($refund->type)->toBe(RefundType::Return);

    // Order and payment refunded_total should not increase until succeeded
    expect($this->order->fresh()->refunded_total)->toBe(0)
        ->and($this->payment->fresh()->refunded_total)->toBe(0);
});

it('refuses refund reservation exceeding remaining payment amount', function () {
    $ledger = app(RefundLedger::class);

    // Reserve 80,000 first
    $ledger->reserve(
        order: $this->order,
        payment: $this->payment,
        amount: 80_000,
        type: RefundType::Return,
        reasonCode: 'defective',
    );

    // Attempting to reserve another 30,000 (total 110,000 > 100,000) must throw 422
    expect(fn () => $ledger->reserve(
        order: $this->order,
        payment: $this->payment,
        amount: 30_000,
        type: RefundType::Goodwill,
        reasonCode: 'goodwill_courtesy',
    ))->toThrow(ValidationException::class);
});

it('marks refund succeeded and increments refunded_total without changing order status if partial', function () {
    Event::fake([OrderRefunded::class]);
    $ledger = app(RefundLedger::class);

    $refund = $ledger->reserve(
        order: $this->order,
        payment: $this->payment,
        amount: 40_000,
        type: RefundType::Return,
        reasonCode: 'defective',
    );

    $ledger->markSucceeded($refund, gatewayReference: 'GATEWAY-REF-123');

    $this->order->refresh();
    $this->payment->refresh();
    $refund->refresh();

    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->gateway_reference)->toBe('GATEWAY-REF-123')
        ->and($refund->succeeded_at)->not->toBeNull()
        ->and($this->order->refunded_total)->toBe(40_000)
        ->and($this->payment->refunded_total)->toBe(40_000)
        ->and($this->order->status)->toBe(OrderStatus::Delivered) // Status NOT changed to Refunded yet!
        ->and($this->payment->status)->toBe(PaymentStatus::Successful);

    Event::assertNotDispatched(OrderRefunded::class);
});

it('transitions order and payment to refunded when cumulative refunds reach payment amount', function () {
    Event::fake([OrderRefunded::class]);
    $ledger = app(RefundLedger::class);

    // Refund 1: 40,000
    $refund1 = $ledger->reserve(
        order: $this->order,
        payment: $this->payment,
        amount: 40_000,
        type: RefundType::Return,
        reasonCode: 'defective',
    );
    $ledger->markSucceeded($refund1);

    // Refund 2: remaining 60,000
    $refund2 = $ledger->reserve(
        order: $this->order,
        payment: $this->payment,
        amount: 60_000,
        type: RefundType::Full,
        reasonCode: 'full_settlement',
    );
    $ledger->markSucceeded($refund2);

    $this->order->refresh();
    $this->payment->refresh();

    expect($this->order->refunded_total)->toBe(100_000)
        ->and($this->payment->refunded_total)->toBe(100_000)
        ->and($this->order->status)->toBe(OrderStatus::Refunded)
        ->and($this->payment->status)->toBe(PaymentStatus::Refunded);

    Event::assertDispatched(OrderRefunded::class, 1);
});
