<?php

namespace App\Services\Returns\DTOs;

final class LineCalculationResult
{
    public function __construct(
        public readonly int $orderItemId,
        public readonly int $orderedQuantity,
        public readonly int $acceptingQuantity,
        public readonly int $grossAmount,
        public readonly int $deductionAmount,
        public readonly int $netAmount,
        public readonly int $targetCumulativeGross,
    ) {}
}
