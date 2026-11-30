<?php

use App\Enums\OrderStatus;

/*
|--------------------------------------------------------------------------
| OrderStatus — the state machine's legal moves. Pure PHP, no application.
|--------------------------------------------------------------------------
*/

it('lets a pending order move to awaiting_payment or cancelled', function () {
    expect(OrderStatus::Pending->canTransitionTo(OrderStatus::AwaitingPayment))->toBeTrue()
        ->and(OrderStatus::Pending->canTransitionTo(OrderStatus::Cancelled))->toBeTrue();
});

it('does not let a pending order jump to paid', function () {
    expect(OrderStatus::Pending->canTransitionTo(OrderStatus::Paid))->toBeFalse();
});

it('lets an awaiting_payment order move to paid or cancelled', function () {
    expect(OrderStatus::AwaitingPayment->canTransitionTo(OrderStatus::Paid))->toBeTrue()
        ->and(OrderStatus::AwaitingPayment->canTransitionTo(OrderStatus::Cancelled))->toBeTrue();
});

it('does not let a paid order go back', function () {
    expect(OrderStatus::Paid->canTransitionTo(OrderStatus::AwaitingPayment))->toBeFalse()
        ->and(OrderStatus::Paid->canTransitionTo(OrderStatus::Pending))->toBeFalse();
});

it('treats refunded and failed as terminal', function (OrderStatus $status) {
    expect($status->allowedTransitions())->toBe([]);
})->with([
    OrderStatus::Refunded,
    OrderStatus::Failed,
]);

it('lets a cancelled order go to paid — the late-payment recovery', function () {
    // A bank callback can land after the order's window closed; when the
    // stock can be re-committed the only way out of cancelled is paid.
    expect(OrderStatus::Cancelled->allowedTransitions())->toBe([OrderStatus::Paid])
        ->and(OrderStatus::Cancelled->canTransitionTo(OrderStatus::Pending))->toBeFalse();
});

it('never allows a status to transition to itself', function (OrderStatus $status) {
    expect($status->canTransitionTo($status))->toBeFalse();
})->with(OrderStatus::cases());

it('walks the full fulfilment chain', function () {
    expect(OrderStatus::Paid->canTransitionTo(OrderStatus::Processing))->toBeTrue()
        ->and(OrderStatus::Processing->canTransitionTo(OrderStatus::Packed))->toBeTrue()
        ->and(OrderStatus::Packed->canTransitionTo(OrderStatus::Shipped))->toBeTrue()
        ->and(OrderStatus::Shipped->canTransitionTo(OrderStatus::Delivered))->toBeTrue()
        ->and(OrderStatus::Delivered->canTransitionTo(OrderStatus::Refunded))->toBeTrue();
});
