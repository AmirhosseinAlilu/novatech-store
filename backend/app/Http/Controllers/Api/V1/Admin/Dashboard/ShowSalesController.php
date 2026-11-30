<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardSalesService;
use App\Support\Admin\DashboardHelpers;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/admin/dashboard/sales — daily revenue buckets for the chart.
 *
 * Permission `dashboard.view`, range 7d|30d|90d|custom, maximum 366 days.
 * Daily points only, zero-filled, keyed by the configured display timezone's calendar day.
 *
 * @see DashboardHelpers::parseRange for date validation
 */
final class ShowSalesController extends Controller
{
    public function __invoke(Request $request, DashboardSalesService $service): JsonResponse
    {
        $validated = $request->validate([
            'range' => ['sometimes', 'string', 'in:7d,30d,90d,custom'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ]);

        $range = $validated['range'] ?? '7d';

        if ($range === 'custom') {
            if (! $request->has('from') || ! $request->has('to')) {
                return ApiResponse::error(
                    'invalid_range',
                    'Custom range requires both `from` and `to`.',
                    422,
                    'from',
                );
            }

            $from = \Illuminate\Support\Carbon::parse($validated['from']);
            $to = \Illuminate\Support\Carbon::parse($validated['to']);

            if ($from->greaterThan($to)) {
                return ApiResponse::error(
                    'invalid_range',
                    '`from` must not be after `to`.',
                    422,
                    'to',
                );
            }

            $days = $from->diffInDays($to) + 1;
            if ($days > DashboardHelpers::MAX_RANGE_DAYS) {
                return ApiResponse::error(
                    'invalid_range',
                    "Custom range may not exceed 366 days (got {$days}).",
                    422,
                    'to',
                );
            }

            $from->startOfDay();
            $to->endOfDay();
            $buckets = $service->dailyBuckets($from, $to);
        } else {
            [$from, $to] = DashboardHelpers::parseRange($range, null, null);
            $buckets = $service->dailyBuckets($from, $to);
        }

        return ApiResponse::success($buckets);
    }
}
