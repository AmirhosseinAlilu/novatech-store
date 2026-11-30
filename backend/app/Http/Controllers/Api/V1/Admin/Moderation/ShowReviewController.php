<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReviewResource;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/reviews/{id} — one review for the moderator.
 */
final class ShowReviewController extends Controller
{
    public function __invoke(Review $review): JsonResponse
    {
        $review->load(['user', 'product', 'images', 'moderator']);

        return ApiResponse::success(new AdminReviewResource($review));
    }
}
