<?php

namespace App\Http\Controllers\Api\V1\Search;

use App\Http\Controllers\Controller;
use App\Models\SearchHistory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/search/history/{id}
 *
 * Forget one remembered search. The row is resolved through the owner's own
 * history — a history entry that is not theirs is a 404, not a 403, so a
 * customer probing ids learns nothing about which entries exist for someone
 * else.
 */
final class DestroySearchHistoryController extends Controller
{
    public function __invoke(Request $request, int $history): JsonResponse
    {
        $entry = SearchHistory::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($history)
            ->firstOrFail();

        $entry->delete();

        return ApiResponse::success(null);
    }
}
