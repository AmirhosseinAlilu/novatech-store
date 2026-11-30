<?php

namespace App\Actions\Reviews;

use App\Models\Product;
use App\Models\Review;
use App\Services\Catalog\ProductAggregateService;
use App\Services\Reviews\ReviewEligibilityService;
use App\Services\Reviews\ReviewImageProcessor;
use App\Services\AuditLogger;
use App\Support\Text\LinkDetector;
use App\Support\Text\UserTextSanitizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turn a customer's words into a review — the gate the submit form hits.
 *
 * The eligibility check runs first so the expensive work never happens
 * for someone who cannot review anyway. The transaction is the only
 * correct place to write the review + its images + any aggregate
 * refresh: one of those failing without the others is a leak.
 */
final class SubmitReviewAction
{
    public function __construct(
        private readonly ReviewEligibilityService $eligibility,
        private readonly ReviewImageProcessor $images,
        private readonly ProductAggregateService $aggregates,
    ) {}

    /**
     * @param  array{rating: int, title?: string|null, body: string}  $data
     * @param  list<UploadedFile>  $imageFiles
     */
    public function execute(\App\Models\User $user, Product $product, array $data, array $imageFiles): Review
    {
        $check = $this->eligibility->check($user, $product);

        match ($check['reason']) {
            'not_authenticated' => throw new \Illuminate\Auth\AuthenticationException,
            'product_unavailable' => throw new \Illuminate\Database\Eloquent\ModelNotFoundException,
            'already_reviewed' => throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('already_reviewed'),
            'not_purchased' => throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('not_purchased'),
            default => null,
        };

        // Text — sanitised to plain text; links are spam-shaped.
        $title = isset($data['title']) ? UserTextSanitizer::clean($data['title']) : null;
        $body = UserTextSanitizer::clean($data['body']);

        if (config('shop.reviews.reject_links')) {
            if (($title !== null && $title !== '' && LinkDetector::contains($title)) || LinkDetector::contains($body)) {
                throw ValidationException::withMessages(['body' => ['contains_links']]);
            }
        }

        $autoApprove = (bool) config('shop.reviews.auto_approve');
        $orderId = $check['order_id'];
        $verified = $orderId !== null;

        try {
            return DB::transaction(function () use ($user, $product, $data, $title, $body, $orderId, $verified, $autoApprove, $imageFiles): Review {
                $review = Review::create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'order_id' => $orderId,
                    'rating' => $data['rating'],
                    'title' => $title !== '' ? $title : null,
                    'body' => $body,
                    'status' => $autoApprove ? 'approved' : 'pending',
                    'is_verified_purchase' => $verified,
                    'approved_at' => $autoApprove ? now() : null,
                ]);

                if ($imageFiles !== []) {
                    $processed = $this->images->process($imageFiles);
                    foreach ($processed as $i => $row) {
                        $review->images()->create([...$row, 'sort_order' => $i]);
                    }
                }

                if ($autoApprove) {
                    $this->aggregates->refresh($product);
                }

                AuditLogger::record('review.submit', 'review', $review->id, $user->id, [
                    'product_id' => $product->id,
                    'verified' => $verified,
                ]);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            // The unique (user_id, product_id) index is the last line of the
            // race defence — two submits in a row can only ever produce one.
            throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('already_reviewed');
        }
    }
}
