<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was placed — the cart became an order.
 *
 * Dispatched after the transaction commits so a listener cannot observe a
 * half-written order. Listeners for email/notification arrive in Phase 10;
 * the event carries ids, not models, so it serialises cleanly for a queue.
 */
final class OrderPlaced implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $orderId,
        public readonly string $orderNumber,
        public readonly int $userId,
    ) {}
}
