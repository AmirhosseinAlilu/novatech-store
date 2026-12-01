<?php

namespace App\Http\Controllers\Api\V1\Search;

use App\Http\Controllers\Controller;
use App\Models\SearchTerm;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/search/popular
 *
 * The storewide top terms — what /search/popular serves. The list is cached
 * under the search cache version for the configured TTL; the logging job
 * bumps the version when it writes, so the popular list cannot serve a stale
 * leaderboard past the counter's own lifetime.
 */
final class ListPopularSearchesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $terms = CacheVersion::remember('search', 'popular', function () {
            return SearchTerm::query()
                ->orderByDesc('searches_count')
                ->orderBy('term')
                ->limit((int) config('catalog.search.popular_limit'))
                ->get(['term', 'searches_count'])
                ->map(fn (SearchTerm $t): array => [
                    'term' => $t->term,
                    'searches_count' => $t->searches_count,
                ])
                ->values()
                ->all();
        }, (int) config('catalog.search.popular_ttl'));

        return ApiResponse::success($terms);
    }
}
