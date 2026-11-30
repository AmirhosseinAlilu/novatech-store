<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnReviewResource;
use App\Models\Product;
use App\Services\Reviews\ReviewEligibilityService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/products/{slug}/review-eligibility
 *
 * Whether the caller may review the product — the answer the WriteReview
 * card asks before it renders a form, so the customer does not fill out a
 * review that will only ever be rejected.
 */
final class ShowReviewEligibilityController extends Controller
{
    public function __invoke(Request $request, string $slug, ReviewEligibilityService $eligibility): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        $check = $eligibility->check($request->user(), $product);

        return ApiResponse::success([
            'can_review' => $check['can_review'],
            'reason' => $check['reason'],
            'my_review' => $check['my_review'] ? new OwnReviewResource($check['my_review']) : null,
            'limits' => [
                'title_max' => config('shop.reviews.title_max'),
                'body_min' => config('shop.reviews.body_min'),
                'body_max' => config('shop.reviews.body_max'),
                'max_images' => config('shop.reviews.max_images'),
                'max_image_kb' => config('shop.reviews.max_image_kb'),
            ],
        ]);
    }
}
