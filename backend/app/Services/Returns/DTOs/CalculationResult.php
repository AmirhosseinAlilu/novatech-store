<?php

namespace App\Services\Returns\DTOs;

final class CalculationResult
{
    /**
     * @param list<LineCalculationResult> $lines
     */
    public function __construct(
        public readonly array $lines,
        public readonly int $itemsGrossTotal,
        public readonly int $itemsDeductionsTotal,
        public readonly int $itemsNetTotal,
        public readonly int $shippingRefund,
        public readonly int $totalRefund,
        public readonly int $remainingRefundable,
        public readonly bool $exceedsRemaining,
        public readonly bool $completesPayment,
    ) {}
}
