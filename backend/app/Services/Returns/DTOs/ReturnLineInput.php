<?php

namespace App\Services\Returns\DTOs;

final class ReturnLineInput
{
    public function __construct(
        public readonly int $orderItemId,
        public readonly int $orderedQuantity,
        public readonly int $lineTotal,
        public readonly int $previouslyRefundedQuantity,
        public readonly int $previouslyRefundedGross,
        public readonly int $acceptingQuantity,
        public readonly int $deductionAmount = 0,
        public readonly bool $isSellerFault = false,
    ) {}
}
