<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order reached `shipped` — the parcel left the warehouse.
 *
 * Dispatched by TransitionOrderStatusAction after the commit that wrote the
 * status change, so listeners see a committed state, not an in-flight one.
 * Ids only — the listener reloads the order itself.
 */
final class OrderShipped implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $orderId,
        public readonly string $orderNumber,
        public readonly int $userId,
    ) {}
}
