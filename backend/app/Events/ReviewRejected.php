<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A review was rejected — the customer is told the reason code, never the
 * moderator's internal note.
 */
final class ReviewRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $reviewId,
        public readonly int $userId,
        public readonly int $productId,
        public readonly string $reason,
    ) {}
}
