<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardBestSellersService;
use App\Support\Admin\DashboardHelpers;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET /api/v1/admin/dashboard/best-sellers — top products by units sold.
 *
 * Permission `dashboard.view`, range 7d|30d|90d|custom, `limit` ≤ 20.
 * Sorted by quantity descending; revenue included per product.
 */
final class ShowBestSellersController extends Controller
{
    public function __invoke(Request $request, DashboardBestSellersService $service): JsonResponse
    {
        $validated = $request->validate([
            'range' => ['sometimes', 'string', 'in:7d,30d,90d,custom'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $range = $validated['range'] ?? '7d';

        if ($range === 'custom') {
            if (! $request->has('from') || ! $request->has('to')) {
                return ApiResponse::error('invalid_range', 'Custom range requires both `from` and `to`.', 422, 'from');
            }
            $from = Carbon::parse($validated['from']);
            $to = Carbon::parse($validated['to']);

            if ($from->greaterThan($to)) {
                return ApiResponse::error('invalid_range', '`from` must not be after `to`.', 422, 'to');
            }

            $days = $from->diffInDays($to) + 1;
            if ($days > DashboardHelpers::MAX_RANGE_DAYS) {
                return ApiResponse::error('invalid_range', "Custom range may not exceed 366 days (got {$days}).", 422, 'to');
            }

            $from->startOfDay();
            $to->endOfDay();
        } else {
            [$from, $to] = DashboardHelpers::parseRange($range, null, null);
        }

        $list = $service->bestSellers($from, $to, (int) ($validated['limit'] ?? 10));

        return ApiResponse::success($list);
    }
}
