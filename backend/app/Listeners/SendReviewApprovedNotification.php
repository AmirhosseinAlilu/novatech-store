<?php

namespace App\Listeners;

use App\Events\ReviewApproved;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReviewApprovedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Review-approved listener.
 */
final class SendReviewApprovedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(ReviewApproved $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $review = Review::with(['product', 'user'])->find($event->reviewId);

        if ($review === null) {
            return;
        }

        try {
            $review->user->notify(new ReviewApprovedNotification($review));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('ReviewApproved notification failed', [
                'review_id' => $review->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
