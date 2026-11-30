<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was cancelled — by the user or the system.
 *
 * Dispatched after the transaction commits. The listener that releases the
 * order's held stock and coupon hooks here, and Phase 10's notifications
 * will too.
 */
final class OrderCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $orderId,
        public readonly string $orderNumber,
        public readonly int $userId,
        public readonly string $reason,
    ) {}
}
