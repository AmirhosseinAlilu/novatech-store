<?php

namespace App\Actions\Reviews;

use App\Enums\ModerationReason;
use App\Enums\ReviewStatus;
use App\Events\ReviewApproved;
use App\Events\ReviewRejected;
use App\Models\Review;
use App\Services\Catalog\ProductAggregateService;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The moderator's judgement — approve or reject a review.
 *
 * Idempotent on re-approval: approving an already-approved review is a
 * no-op 200, not a duplicate notification or a second audit row. The state
 * machine is what decides; this action only writes what changed.
 */
final class ModerateReviewAction
{
    public function __construct(
        private readonly ProductAggregateService $aggregates,
    ) {}

    public function approve(Review $review, \App\Models\User $moderator): Review
    {
        // Idempotent first — approving an already-approved review is a
        // no-op 200, not a validation error, not a duplicate notification.
        if ($review->status === ReviewStatus::Approved) {
            return $review;
        }

        if (! $review->status->canTransitionTo(ReviewStatus::Approved)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot approve review from status '{$review->status->value}'."],
            ]);
        }

        return DB::transaction(function () use ($review, $moderator): Review {
            $review->refresh();

            $review->status = ReviewStatus::Approved;
            $review->moderated_by = $moderator->id;
            $review->moderated_at = now();
            $review->moderation_reason = null;
            $review->moderation_note = null;
            $review->approved_at = now();
            $review->save();

            $this->aggregates->refresh($review->product);

            AuditLogger::record('review.approve', 'review', $review->id, $moderator->id, [
                'product_id' => $review->product_id,
            ]);

            ReviewApproved::dispatch($review->id, $review->user_id, $review->product_id, $review->revision);

            return $review;
        });
    }

    public function reject(Review $review, \App\Models\User $moderator, string $reason, ?string $note): Review
    {
        $reasonEnum = ModerationReason::tryFrom($reason);
        if ($reasonEnum === null) {
            throw ValidationException::withMessages(['reason' => ['invalid_reason']]);
        }

        if ($review->status === ReviewStatus::Rejected) {
            return $review;
        }

        if (! $review->status->canTransitionTo(ReviewStatus::Rejected)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot reject review from status '{$review->status->value}'."],
            ]);
        }

        return DB::transaction(function () use ($review, $moderator, $reasonEnum, $note): Review {
            $review->refresh();

            $review->status = ReviewStatus::Rejected;
            $review->moderated_by = $moderator->id;
            $review->moderated_at = now();
            $review->moderation_reason = $reasonEnum->value;
            $review->moderation_note = $note !== '' ? $note : null;
            $review->approved_at = null;
            $review->save();

            $this->aggregates->refresh($review->product);

            AuditLogger::record('review.reject', 'review', $review->id, $moderator->id, [
                'product_id' => $review->product_id,
                'reason' => $reasonEnum->value,
            ]);

            ReviewRejected::dispatch($review->id, $review->user_id, $review->product_id, $reasonEnum->value);

            return $review;
        });
    }
}
