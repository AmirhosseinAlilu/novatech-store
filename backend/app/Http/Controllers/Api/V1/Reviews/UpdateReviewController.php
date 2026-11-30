<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Actions\Reviews\UpdateReviewAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reviews\UpdateReviewRequest;
use App\Http\Resources\OwnReviewResource;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PATCH /api/v1/reviews/{id} — edit the caller's own review.
 *
 * Images are immutable: changing them means deleting the review and
 * resubmitting. The edit always returns the review to pending — a
 * moderator must re-judge it, so the public list drops it until approved.
 */
final class UpdateReviewController extends Controller
{
    public function __invoke(UpdateReviewRequest $request, int $review, UpdateReviewAction $action): JsonResponse
    {
        $row = Review::query()->findOrFail($review);

        if ($row->user_id !== $request->user()->id) {
            abort(404);
        }

        $action->execute($row, $request->validated());

        return ApiResponse::success(new OwnReviewResource($row->fresh(['product', 'images'])));
    }
}
