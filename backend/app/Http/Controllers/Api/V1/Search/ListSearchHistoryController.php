<?php

namespace App\Http\Controllers\Api\V1\Search;

use App\Http\Controllers\Controller;
use App\Http\Resources\SearchHistoryResource;
use App\Models\SearchHistory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/search/history
 *
 * The signed-in user's recent searches, newest first, capped at the
 * configured count. A guest has no history — the route is behind auth:sanctum
 * so this controller never sees one.
 */
final class ListSearchHistoryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $items = SearchHistory::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_searched_at')
            ->orderByDesc('id')
            ->limit((int) config('catalog.search.history_limit'))
            ->get();

        return ApiResponse::success(SearchHistoryResource::collection($items));
    }
}
