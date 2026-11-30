<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnReviewResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/account/reviews — the caller's own reviews, every status.
 *
 * This is where a customer sees their pending words, the reason code the
 * moderator attached to a rejection, and the products they have already
 * judged.
 */
final class ListOwnReviewsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $reviews = $request->user()->reviews()
            ->with(['product.primaryImage', 'images'])
            ->orderByDesc('created_at')
            ->paginate(min(max(1, (int) $request->query('per_page', 10)), 30));

        return ApiResponse::success(
            OwnReviewResource::collection($reviews),
            ApiResponse::paginationMeta($reviews),
        );
    }
}
