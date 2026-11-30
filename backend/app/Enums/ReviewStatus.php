<?php

namespace App\Enums;

/**
 * The moderation state of a review.
 *
 * Pending is the default — a review is invisible publicly until a
 * moderator approves it. Approved → rejected and rejected → approved both
 * exist because moderation is reversible; a re-review after an edit is a
 * new judgement, not a final state.
 */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Approved, self::Rejected],
            self::Approved => [self::Rejected],
            self::Rejected => [self::Approved],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
