<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Actions\Reviews\ModerateReviewAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReviewResource;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/admin/reviews/{id}/approve — publish the review.
 */
final class ApproveReviewController extends Controller
{
    public function __invoke(Request $request, Review $review, ModerateReviewAction $action): JsonResponse
    {
        try {
            $action->approve($review, $request->user());
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_approve', $e->getMessage(), 422);
        }

        return ApiResponse::success(new AdminReviewResource($review->fresh(['user', 'product', 'images', 'moderator'])));
    }
}
