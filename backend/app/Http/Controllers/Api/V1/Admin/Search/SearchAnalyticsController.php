<?php

namespace App\Http\Controllers\Api\V1\Admin\Search;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SearchAnalyticsController extends Controller
{
    public function analytics(Request $request): JsonResponse
    {
        $topSearches = DB::table('search_terms')
            ->select(['id', 'term', 'normalized_term', 'searches_count', 'zero_results_count', 'last_searched_at'])
            ->orderByDesc('searches_count')
            ->limit(15)
            ->get();

        $zeroResults = DB::table('search_terms')
            ->select(['id', 'term', 'normalized_term', 'searches_count', 'zero_results_count', 'last_searched_at'])
            ->where('zero_results_count', '>', 0)
            ->orderByDesc('zero_results_count')
            ->limit(15)
            ->get();

        $dailyTrends = DB::table('search_term_daily')
            ->select('date', DB::raw('SUM(searches_count) as total_searches'), DB::raw('SUM(zero_results_count) as total_zero_results'))
            ->groupBy('date')
            ->orderByDesc('date')
            ->limit(30)
            ->get();

        $totalSearches30d = (int) DB::table('search_term_daily')->sum('searches_count');
        $totalZero30d = (int) DB::table('search_term_daily')->sum('zero_results_count');
        $uniqueQueries = (int) DB::table('search_terms')->count();
        $zeroRate = $totalSearches30d > 0 ? round(($totalZero30d / $totalSearches30d) * 100, 2) : 0;

        return ApiResponse::success([
            'summary' => [
                'total_searches_30d' => $totalSearches30d,
                'total_zero_results_30d' => $totalZero30d,
                'zero_results_rate_percent' => $zeroRate,
                'unique_queries_count' => $uniqueQueries,
            ],
            'top_searches' => $topSearches,
            'zero_results' => $zeroResults,
            'daily_trends' => $dailyTrends,
        ]);
    }
}
