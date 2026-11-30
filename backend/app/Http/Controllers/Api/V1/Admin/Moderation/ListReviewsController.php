<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReviewResource;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/admin/reviews — the moderation queue.
 *
 * The moderator's list of everything that needs a decision, filterable by
 * status, rating, product and a free-text search on body and title.
 */
final class ListReviewsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $status = $request->query('status', 'pending');
        if (! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return ApiResponse::error('invalid_status', 'Invalid moderation status.', 422);
        }

        $query = Review::query()
            ->with(['user', 'product', 'images', 'moderator'])
            ->where('status', $status);

        if ($rating = $request->query('rating')) {
            $rating = (int) $rating;
            if ($rating >= 1 && $rating <= 5) {
                $query->where('rating', $rating);
            }
        }

        if ($productId = $request->query('product')) {
            $query->where('product_id', (int) $productId);
        }

        if ($q = $request->query('q')) {
            $query->where(function ($sub) use ($q): void {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('body', 'like', "%{$q}%");
            });
        }

        $perPage = min(max(1, (int) $request->query('per_page', 20)), 50);
        $reviews = $query->orderByDesc('created_at')->paginate($perPage);

        $counts = Review::query()
            ->select('status', DB::raw('count(*) as n'))
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();

        return ApiResponse::success(
            AdminReviewResource::collection($reviews),
            array_merge(
                ApiResponse::paginationMeta($reviews),
                ['counts' => [
                    'pending' => $counts['pending'] ?? 0,
                    'approved' => $counts['approved'] ?? 0,
                    'rejected' => $counts['rejected'] ?? 0,
                ]],
            ),
        );
    }
}
