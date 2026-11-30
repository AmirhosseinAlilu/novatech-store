<?php

namespace Tests\Unit\Returns;

use App\Services\Returns\RefundCalculator;
use App\Services\Returns\DTOs\ReturnLineInput;
use App\Services\Returns\DTOs\CalculationResult;

it('calculates gross and net refund for a single line without prior returns', function () {
    $calculator = new RefundCalculator();

    $input = new ReturnLineInput(
        orderItemId: 1,
        orderedQuantity: 2,
        lineTotal: 100_000, // 50,000 per unit
        previouslyRefundedQuantity: 0,
        previouslyRefundedGross: 0,
        acceptingQuantity: 1,
        deductionAmount: 5_000,
        isSellerFault: true,
    );

    $result = $calculator->calculate(
        lines: [$input],
        shippingTotal: 20_000,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: false,
        adminShippingOverride: null,
        paidPaymentAmount: 120_000,
        committedRefunds: 0,
    );

    expect($result->lines)->toHaveCount(1);
    $lineResult = $result->lines[0];

    expect($lineResult->grossAmount)->toBe(50_000)
        ->and($lineResult->deductionAmount)->toBe(5_000)
        ->and($lineResult->netAmount)->toBe(45_000)
        ->and($result->shippingRefund)->toBe(0) // not completing all goods
        ->and($result->totalRefund)->toBe(45_000)
        ->and($result->remainingRefundable)->toBe(120_000)
        ->and($result->exceedsRemaining)->toBeFalse()
        ->and($result->completesPayment)->toBeFalse();
});

it('exact reconciliation on the final unit prevents rounding drift', function () {
    $calculator = new RefundCalculator();

    // 100,000 for 3 units = 33,333.33 per unit
    // First unit: round(100,000 * 1 / 3) = 33,333
    // Second unit: round(100,000 * 2 / 3) = 66,667 -> delta = 33,334
    // Third unit: must equal 100,000 - 66,667 = 33,333, exact sum 100,000!

    // Step 1: accept 2 units
    $input1 = new ReturnLineInput(
        orderItemId: 1,
        orderedQuantity: 3,
        lineTotal: 100_000,
        previouslyRefundedQuantity: 0,
        previouslyRefundedGross: 0,
        acceptingQuantity: 2,
        deductionAmount: 0,
        isSellerFault: false,
    );

    $res1 = $calculator->calculate(
        lines: [$input1],
        shippingTotal: 0,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: false,
        adminShippingOverride: null,
        paidPaymentAmount: 100_000,
        committedRefunds: 0,
    );

    expect($res1->lines[0]->grossAmount)->toBe(66_667);

    // Step 2: accept the 3rd (final) unit
    $input2 = new ReturnLineInput(
        orderItemId: 1,
        orderedQuantity: 3,
        lineTotal: 100_000,
        previouslyRefundedQuantity: 2,
        previouslyRefundedGross: 66_667,
        acceptingQuantity: 1,
        deductionAmount: 0,
        isSellerFault: false,
    );

    $res2 = $calculator->calculate(
        lines: [$input2],
        shippingTotal: 0,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: true,
        adminShippingOverride: null,
        paidPaymentAmount: 100_000,
        committedRefunds: 66_667,
    );

    expect($res2->lines[0]->grossAmount)->toBe(33_333)
        ->and($res1->lines[0]->grossAmount + $res2->lines[0]->grossAmount)->toBe(100_000);
});

it('refunds shipping only on seller fault completing all goods unless overridden', function () {
    $calculator = new RefundCalculator();

    $input = new ReturnLineInput(
        orderItemId: 1,
        orderedQuantity: 1,
        lineTotal: 50_000,
        previouslyRefundedQuantity: 0,
        previouslyRefundedGross: 0,
        acceptingQuantity: 1,
        deductionAmount: 0,
        isSellerFault: true,
    );

    // Case 1: seller fault, completing all goods => refunds shipping
    $res1 = $calculator->calculate(
        lines: [$input],
        shippingTotal: 15_000,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: true,
        adminShippingOverride: null,
        paidPaymentAmount: 65_000,
        committedRefunds: 0,
    );
    expect($res1->shippingRefund)->toBe(15_000)
        ->and($res1->totalRefund)->toBe(65_000)
        ->and($res1->completesPayment)->toBeTrue();

    // Case 2: customer choice (not seller fault) => no shipping refund
    $inputChoice = new ReturnLineInput(
        orderItemId: 1,
        orderedQuantity: 1,
        lineTotal: 50_000,
        previouslyRefundedQuantity: 0,
        previouslyRefundedGross: 0,
        acceptingQuantity: 1,
        deductionAmount: 0,
        isSellerFault: false,
    );
    $res2 = $calculator->calculate(
        lines: [$inputChoice],
        shippingTotal: 15_000,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: true,
        adminShippingOverride: null,
        paidPaymentAmount: 65_000,
        committedRefunds: 0,
    );
    expect($res2->shippingRefund)->toBe(0)
        ->and($res2->totalRefund)->toBe(50_000);

    // Case 3: customer choice, but admin explicitly overrides shipping refund = true
    $res3 = $calculator->calculate(
        lines: [$inputChoice],
        shippingTotal: 15_000,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: true,
        adminShippingOverride: true,
        paidPaymentAmount: 65_000,
        committedRefunds: 0,
    );
    expect($res3->shippingRefund)->toBe(15_000)
        ->and($res3->totalRefund)->toBe(65_000);
});

it('flags exceedsRemaining when total refund exceeds payment balance', function () {
    $calculator = new RefundCalculator();

    $input = new ReturnLineInput(
        orderItemId: 1,
        orderedQuantity: 1,
        lineTotal: 50_000,
        previouslyRefundedQuantity: 0,
        previouslyRefundedGross: 0,
        acceptingQuantity: 1,
        deductionAmount: 0,
        isSellerFault: false,
    );

    $res = $calculator->calculate(
        lines: [$input],
        shippingTotal: 0,
        shippingAlreadyRefunded: false,
        allOrderGoodsCompleted: true,
        adminShippingOverride: null,
        paidPaymentAmount: 50_000,
        committedRefunds: 40_000, // only 10,000 remains!
    );

    expect($res->totalRefund)->toBe(50_000)
        ->and($res->remainingRefundable)->toBe(10_000)
        ->and($res->exceedsRemaining)->toBeTrue();
});

it('satisfies mathematical property invariants over 500 randomized iterations', function () {
    $calculator = new RefundCalculator();
    $seed = 133742;
    mt_srand($seed);

    for ($iter = 0; $iter < 500; $iter++) {
        $orderedQty = mt_rand(1, 10);
        $lineTotal = mt_rand(1_000, 10_000_000); // 1,000 to 10M rials
        $shippingTotal = mt_rand(0, 500_000);
        $paidAmount = $lineTotal + $shippingTotal;

        // Simulate returning items across multiple batches until all items returned
        $returnedQty = 0;
        $refundedGrossTotal = 0;

        while ($returnedQty < $orderedQty) {
            $accepting = mt_rand(1, $orderedQty - $returnedQty);
            $isSellerFault = (bool) mt_rand(0, 1);
            $deduction = mt_rand(0, 500); // small deduction

            $input = new ReturnLineInput(
                orderItemId: 1,
                orderedQuantity: $orderedQty,
                lineTotal: $lineTotal,
                previouslyRefundedQuantity: $returnedQty,
                previouslyRefundedGross: $refundedGrossTotal,
                acceptingQuantity: $accepting,
                deductionAmount: $deduction,
                isSellerFault: $isSellerFault,
            );

            $isCompleting = ($returnedQty + $accepting) === $orderedQty;

            $res = $calculator->calculate(
                lines: [$input],
                shippingTotal: $shippingTotal,
                shippingAlreadyRefunded: false,
                allOrderGoodsCompleted: $isCompleting,
                adminShippingOverride: false, // keep shipping off for pure line invariant
                paidPaymentAmount: $paidAmount,
                committedRefunds: $refundedGrossTotal,
            );

            $lineRes = $res->lines[0];

            // Invariant 1: Gross is never negative
            expect($lineRes->grossAmount)->toBeGreaterThanOrEqual(0, "Seed {$seed}, iter {$iter}: negative gross");

            // Invariant 2: Net equals gross minus deduction (bounded at 0)
            expect($lineRes->netAmount)->toBe(max(0, $lineRes->grossAmount - $deduction));

            $refundedGrossTotal += $lineRes->grossAmount;
            $returnedQty += $accepting;

            // Invariant 3: Cumulative gross never exceeds lineTotal
            expect($refundedGrossTotal)->toBeLessThanOrEqual($lineTotal, "Seed {$seed}, iter {$iter}: cumulative gross exceeded lineTotal");
        }

        // Invariant 4: When all units are returned, cumulative gross equals EXACTLY lineTotal!
        expect($refundedGrossTotal)->toBe($lineTotal, "Seed {$seed}, iter {$iter}: cumulative gross did not match lineTotal");
    }
});
