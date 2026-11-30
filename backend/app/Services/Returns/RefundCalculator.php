<?php

namespace App\Services\Returns;

use App\Services\Returns\DTOs\CalculationResult;
use App\Services\Returns\DTOs\LineCalculationResult;
use App\Services\Returns\DTOs\ReturnLineInput;

final class RefundCalculator
{
    public function __construct(
        private readonly bool $refundShippingOnFault = true,
    ) {}

    /**
     * Calculate deterministic refund amounts for a proposed return inspection.
     *
     * @param list<ReturnLineInput> $lines
     * @param int $shippingTotal Total shipping paid on the order
     * @param bool $shippingAlreadyRefunded Whether shipping has already been refunded on a prior return
     * @param bool $allOrderGoodsCompleted Whether this return inspection accepts the last remaining goods of the order
     * @param bool|null $adminShippingOverride Admin explicit override (true=refund shipping, false=do not refund, null=policy default)
     * @param int $paidPaymentAmount Total amount successfully paid on the order's payment
     * @param int $committedRefunds Sum of all pending, manual_pending, and succeeded refunds on this payment
     */
    public function calculate(
        array $lines,
        int $shippingTotal,
        bool $shippingAlreadyRefunded,
        bool $allOrderGoodsCompleted,
        ?bool $adminShippingOverride,
        int $paidPaymentAmount,
        int $committedRefunds,
    ): CalculationResult {
        $lineResults = [];
        $itemsGrossTotal = 0;
        $itemsDeductionsTotal = 0;
        $itemsNetTotal = 0;
        $allLinesSellerFault = true;

        foreach ($lines as $line) {
            $q = $line->orderedQuantity;
            $lineTotal = $line->lineTotal;
            $r = $line->previouslyRefundedQuantity;
            $a = $line->previouslyRefundedGross;
            $k = $line->acceptingQuantity;

            if (! $line->isSellerFault) {
                $allLinesSellerFault = false;
            }

            if ($q <= 0 || $k <= 0) {
                $gross = 0;
                $target = $a;
            } elseif (($r + $k) >= $q) {
                // Exact reconciliation on the final unit: target equals lineTotal exactly!
                $target = $lineTotal;
                $gross = max(0, $target - $a);
            } else {
                // Round half up to avoid drift
                $target = (int) round(($lineTotal * ($r + $k)) / $q, 0, PHP_ROUND_HALF_UP);
                $gross = max(0, $target - $a);
            }

            $deduction = max(0, min($gross, $line->deductionAmount));
            $net = max(0, $gross - $deduction);

            $lineResults[] = new LineCalculationResult(
                orderItemId: $line->orderItemId,
                orderedQuantity: $q,
                acceptingQuantity: $k,
                grossAmount: $gross,
                deductionAmount: $deduction,
                netAmount: $net,
                targetCumulativeGross: $target,
            );

            $itemsGrossTotal += $gross;
            $itemsDeductionsTotal += $deduction;
            $itemsNetTotal += $net;
        }

        // Shipping refund logic
        $shippingRefund = 0;
        if (! $shippingAlreadyRefunded && $shippingTotal > 0) {
            if ($adminShippingOverride === true) {
                $shippingRefund = $shippingTotal;
            } elseif ($adminShippingOverride === false) {
                $shippingRefund = 0;
            } else {
                // Default policy: seller fault on ALL returned lines AND completing the order's goods
                if ($this->refundShippingOnFault && $allLinesSellerFault && $allOrderGoodsCompleted && count($lines) > 0) {
                    $shippingRefund = $shippingTotal;
                }
            }
        }

        $totalRefund = $itemsNetTotal + $shippingRefund;
        $remainingRefundable = max(0, $paidPaymentAmount - $committedRefunds);
        $exceedsRemaining = $totalRefund > $remainingRefundable;
        $completesPayment = ($totalRefund === $remainingRefundable) && $remainingRefundable > 0;

        return new CalculationResult(
            lines: $lineResults,
            itemsGrossTotal: $itemsGrossTotal,
            itemsDeductionsTotal: $itemsDeductionsTotal,
            itemsNetTotal: $itemsNetTotal,
            shippingRefund: $shippingRefund,
            totalRefund: $totalRefund,
            remainingRefundable: $remainingRefundable,
            exceedsRemaining: $exceedsRemaining,
            completesPayment: $completesPayment,
        );
    }
}
