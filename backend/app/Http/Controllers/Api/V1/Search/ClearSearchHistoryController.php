<?php

namespace App\Http\Controllers\Api\V1\Search;

use App\Http\Controllers\Controller;
use App\Models\SearchHistory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/search/history
 *
 * Forget every remembered search of the signed-in user — the "clear all"
 * button on the history panel. Other users' rows are untouched by
 * construction: the delete is constrained to the caller's own id.
 */
final class ClearSearchHistoryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        SearchHistory::query()
            ->where('user_id', $request->user()->id)
            ->delete();

        return ApiResponse::success(null);
    }
}
