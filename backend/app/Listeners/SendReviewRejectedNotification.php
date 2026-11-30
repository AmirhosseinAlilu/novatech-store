<?php

namespace App\Listeners;

use App\Enums\ModerationReason;
use App\Events\ReviewRejected;
use App\Models\Review;
use App\Notifications\ReviewRejectedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Review-rejected listener.
 */
final class SendReviewRejectedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(ReviewRejected $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $review = Review::with(['product', 'user'])->find($event->reviewId);

        if ($review === null) {
            return;
        }

        try {
            $review->user->notify(
                new ReviewRejectedNotification($review, ModerationReason::from($event->reason)),
            );
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('ReviewRejected notification failed', [
                'review_id' => $review->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
