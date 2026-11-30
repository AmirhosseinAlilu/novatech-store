<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\RevenueStatusGroup;
use App\Models\Orders\Order;
use App\Support\Admin\DashboardHelpers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Daily sales buckets for the revenue chart.
 *
 * Returns one row per calendar day (in the configured display timezone) within
 * [from, to], zero-filled. All data is keyed by display-timezone day so
 * requests near midnight UTC land on the correct local calendar day. No
 * month-level grouping is done here — the frontend formats dates client-side
 * from the <= 366 daily points.
 */
final class DashboardSalesService
{
    public function __construct(
        private readonly DashboardHelpers $helpers,
    ) {}

    /**
     * @return list<array{date: string, revenue: int, orders: int}>
     */
    public function dailyBuckets(Carbon $from, Carbon $to): array
    {
        return Cache::store()->remember(
            DashboardHelpers::cacheKey('sales', 0, $from, $to),
            DashboardHelpers::CACHE_TTL_SECONDS,
            fn (): array => $this->query($from, $to),
        );
    }

    /**
     * @return list<array{date: string, revenue: int, orders: int}>
     */
    private function query(Carbon $from, Carbon $to): array
    {
        $statuses = RevenueStatusGroup::statuses();
        $statusValues = array_map(fn ($s) => $s->value, $statuses);

        $tz = DashboardHelpers::timezone();
        $offsetMinutes = (int) Carbon::now($tz)->utcOffset();

        $query = DB::table('orders')
            ->whereIn('status', $statusValues)
            ->whereBetween('paid_at', [$from->toDateTimeString(), $to->toDateTimeString()]);

        // Get actual sales per display-timezone calendar day
        if ($offsetMinutes === 0) {
            $rows = $query
                ->select([
                    DB::raw('DATE(paid_at) as sale_date'),
                    DB::raw('SUM(grand_total) as revenue'),
                    DB::raw('COUNT(*) as orders'),
                ])
                ->groupBy('sale_date')
                ->orderBy('sale_date')
                ->get();
        } else {
            $rows = $query
                ->select([
                    DB::raw('SUM(grand_total) as revenue'),
                    DB::raw('COUNT(*) as orders'),
                ])
                ->selectRaw('DATE(DATE_ADD(paid_at, INTERVAL ? MINUTE)) as sale_date', [$offsetMinutes])
                ->groupBy('sale_date')
                ->orderBy('sale_date')
                ->get();
        }

        // Index actual results by date string
        $actual = $rows->keyBy('sale_date')->map(fn ($row) => [
            'revenue' => (int) $row->revenue,
            'orders' => (int) $row->orders,
        ]);

        // Merge into zero-filled skeleton
        $zeros = DashboardHelpers::zeroFilledDays($from, $to);

        return $zeros->map(function ($_, string $date) use ($actual): array {
            $data = $actual->get($date, null);
            return [
                'date' => $date,
                'revenue' => $data['revenue'] ?? 0,
                'orders' => $data['orders'] ?? 0,
            ];
        })->values()->all();
    }
}
