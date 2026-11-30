<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Actions\Reviews\DeleteReviewAction;
use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/reviews/{id} — hard-delete the caller's own review.
 *
 * Deletes the row and its image files, so the customer may review the
 * product again. A stranger's id answers 404 — the API does not confirm
 * whether the review exists.
 */
final class DestroyReviewController extends Controller
{
    public function __invoke(Request $request, int $review, DeleteReviewAction $action): JsonResponse
    {
        $row = Review::query()->findOrFail($review);

        if ($row->user_id !== $request->user()->id) {
            abort(404);
        }

        $action->execute($row);

        return ApiResponse::success(null, [], 204);
    }
}
