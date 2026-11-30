<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A review was approved — the customer sees the product page count their
 * words now.
 *
 * `revision` is on the event because a re-approval after an edit is a new
 * thing — the notification dedupe key leans on it to tell first approval
 * from "approved again".
 */
final class ReviewApproved implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $reviewId,
        public readonly int $userId,
        public readonly int $productId,
        public readonly int $revision,
    ) {}
}
