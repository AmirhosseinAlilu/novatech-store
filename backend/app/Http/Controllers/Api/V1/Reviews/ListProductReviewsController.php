<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use App\Services\Reviews\ReviewSummaryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/products/{slug}/reviews
 *
 * The approved reviews for a product — the public list the section header
 * and cards render. Only `approved` is visible; a pending or rejected
 * review is nobody's business here.
 */
final class ListProductReviewsController extends Controller
{
    public function __invoke(Request $request, string $slug, ReviewSummaryService $summary): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        $sort = $request->query('sort', 'newest');
        if (! in_array($sort, ['newest', 'rating_desc', 'rating_asc'], true)) {
            return ApiResponse::error('invalid_sort', 'Invalid sort option.', 422);
        }

        $rating = $request->query('rating');
        $withImages = $request->boolean('with_images');
        $verified = $request->boolean('verified');

        $query = $product->reviews()
            ->approved()
            ->with(['images', 'user']);

        if ($rating !== null && $rating !== '') {
            $rating = (int) $rating;
            if ($rating < 1 || $rating > 5) {
                return ApiResponse::error('invalid_rating', 'Invalid rating filter.', 422);
            }
            $query->where('rating', $rating);
        }

        if ($withImages) {
            $query->whereHas('images');
        }

        if ($verified) {
            $query->where('is_verified_purchase', true);
        }

        match ($sort) {
            'rating_desc' => $query->orderByDesc('rating')->orderByDesc('created_at'),
            'rating_asc' => $query->orderBy('rating')->orderByDesc('created_at'),
            default => $query->orderByDesc('created_at'),
        };

        $perPage = min(max(1, (int) $request->query('per_page', 10)), 30);
        $reviews = $query->paginate($perPage);

        return ApiResponse::success(
            ReviewResource::collection($reviews),
            array_merge(
                ApiResponse::paginationMeta($reviews),
                ['summary' => $summary->forProduct($product)],
            ),
        );
    }
}
