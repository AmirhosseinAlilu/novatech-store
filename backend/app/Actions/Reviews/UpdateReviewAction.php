<?php

namespace App\Actions\Reviews;

use App\Models\Review;
use App\Services\Catalog\ProductAggregateService;
use App\Support\Text\LinkDetector;
use App\Support\Text\UserTextSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit an existing review — rating, title, body only.
 *
 * Images are immutable after submit because the upload pipeline's output
 * is not editable in place; changing them means deleting the review and
 * resubmitting. An edited review always goes back to pending — a moderator
 * must re-judge it, so the public list and aggregates drop it until
 * approved again.
 */
final class UpdateReviewAction
{
    public function __construct(
        private readonly ProductAggregateService $aggregates,
    ) {}

    /**
     * @param  array{rating?: int, title?: string|null, body?: string}  $data
     */
    public function execute(Review $review, array $data): Review
    {
        return DB::transaction(function () use ($review, $data): Review {
            if (isset($data['rating'])) {
                $review->rating = $data['rating'];
            }
            if (array_key_exists('title', $data)) {
                $title = $data['title'] !== null ? UserTextSanitizer::clean($data['title']) : null;
                $review->title = $title !== '' ? $title : null;
            }
            if (isset($data['body'])) {
                $body = UserTextSanitizer::clean($data['body']);

                if (config('shop.reviews.reject_links') && LinkDetector::contains($body)) {
                    throw ValidationException::withMessages(['body' => ['contains_links']]);
                }
                $review->body = $body;
            }

            // Any content change re-moderates — the public version is only
            // as good as the last approval, and the last approval predates
            // this edit.
            $review->status = 'pending';
            $review->revision += 1;
            $review->moderated_by = null;
            $review->moderated_at = null;
            $review->moderation_reason = null;
            $review->moderation_note = null;
            $review->approved_at = null;
            $review->save();

            $this->aggregates->refresh($review->product);

            return $review;
        });
    }
}
