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
 * POST /api/v1/admin/reviews/{id}/reject — reject the review.
 *
 * `reason` is required — a moderator who cannot say why they rejected a
 * review has not rejected it. `note` is optional and internal.
 */
final class RejectReviewController extends Controller
{
    public function __invoke(Request $request, Review $review, ModerateReviewAction $action): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'in:spam,offensive,off_topic,personal_info,fake,other'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $action->reject($review, $request->user(), $validated['reason'], $validated['note'] ?? null);
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_reject', $e->getMessage(), 422);
        }

        return ApiResponse::success(new AdminReviewResource($review->fresh(['user', 'product', 'images', 'moderator'])));
    }
}
