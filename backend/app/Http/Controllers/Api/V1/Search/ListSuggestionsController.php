<?php

namespace App\Http\Controllers\Api\V1\Search;

use App\Actions\Catalog\GetSearchSuggestions;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/search/suggestions?q=
 *
 * The search box's autocomplete — a short, shaped payload the frontend can
 * render directly as a dropdown. The three sections are capped so the
 * response stays a suggestion list rather than a search results page.
 */
final class ListSuggestionsController extends Controller
{
    public function __invoke(Request $request, GetSearchSuggestions $suggestions): JsonResponse
    {
        $term = (string) $request->query('q', '');

        if (mb_strlen($term) < (int) config('catalog.search.min_length')) {
            return ApiResponse::error(
                'invalid_term',
                'The query must be at least '.config('catalog.search.min_length').' characters.',
                422,
                'q',
            );
        }

        if (mb_strlen($term) > (int) config('catalog.search.max_length')) {
            return ApiResponse::error(
                'invalid_term',
                'The query must be at most '.config('catalog.search.max_length').' characters.',
                422,
                'q',
            );
        }

        return ApiResponse::success($suggestions->execute($term));
    }
}
