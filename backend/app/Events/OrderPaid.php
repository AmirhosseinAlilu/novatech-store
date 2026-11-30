<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was paid — money is in, stock is committed.
 *
 * Dispatched after the transaction commits. The listener that removes the
 * purchased lines from the user's cart hooks here, and the email/
 * notification listeners for Phase 10 will too.
 */
final class OrderPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $orderId,
        public readonly string $orderNumber,
        public readonly int $userId,
        public readonly int $paymentId,
    ) {}
}
