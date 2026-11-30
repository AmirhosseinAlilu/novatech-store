<?php

namespace App\Http\Controllers\Api\V1\Agent\Reviews;

use App\Models\Review;
use App\Support\ApiResponse;
use App\Support\Security\UntrustedText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PendingReviewsController
{
    /**
     * GET /api/v1/agent/reviews/pending
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $limit = min((int) ($validated['limit'] ?? 10), 25);

        $reviews = Review::query()
            ->where('status', 'pending')
            ->with('product')
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->map(function (Review $review) {
                return array_merge([
                    'id' => $review->id,
                    'product_id' => $review->product_id,
                    'product_name' => $review->product?->name ?? '',
                    'rating' => (int) $review->rating,
                    'created_at' => $review->created_at?->toIso8601ZuluString(),
                ], UntrustedText::wrap($review->comment ?? $review->body));
            });

        return ApiResponse::success([
            'reviews' => $reviews,
            'count' => $reviews->count(),
        ]);
    }
}
