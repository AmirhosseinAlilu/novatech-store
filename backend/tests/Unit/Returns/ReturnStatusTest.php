<?php

namespace Tests\Unit\Returns;

use App\Enums\ReturnStatus;

it('verifies allowedTransitions for ReturnStatus matches state machine specification', function () {
    expect(ReturnStatus::Draft->allowedTransitions())->toEqualCanonicalizing([
        ReturnStatus::Requested,
        ReturnStatus::Cancelled,
    ]);

    expect(ReturnStatus::Requested->allowedTransitions())->toEqualCanonicalizing([
        ReturnStatus::Approved,
        ReturnStatus::Rejected,
        ReturnStatus::Cancelled,
    ]);

    expect(ReturnStatus::Approved->allowedTransitions())->toEqualCanonicalizing([
        ReturnStatus::Received,
        ReturnStatus::Cancelled,
    ]);

    expect(ReturnStatus::Received->allowedTransitions())->toEqualCanonicalizing([
        ReturnStatus::RefundPending,
        ReturnStatus::ClosedNoRefund,
    ]);

    expect(ReturnStatus::RefundPending->allowedTransitions())->toEqualCanonicalizing([
        ReturnStatus::Completed,
    ]);

    // Terminal states allow no further transitions
    expect(ReturnStatus::Completed->allowedTransitions())->toBeEmpty();
    expect(ReturnStatus::ClosedNoRefund->allowedTransitions())->toBeEmpty();
    expect(ReturnStatus::Rejected->allowedTransitions())->toBeEmpty();
    expect(ReturnStatus::Cancelled->allowedTransitions())->toBeEmpty();
});

it('tests full from x to matrix for canTransitionTo', function (ReturnStatus $from, ReturnStatus $to, bool $expected) {
    expect($from->canTransitionTo($to))->toBe($expected);
})->with(function () {
    $cases = [];
    foreach (ReturnStatus::cases() as $from) {
        foreach (ReturnStatus::cases() as $to) {
            $allowed = in_array($to, $from->allowedTransitions(), true);
            $cases["{$from->value} -> {$to->value}"] = [$from, $to, $allowed];
        }
    }
    return $cases;
});
