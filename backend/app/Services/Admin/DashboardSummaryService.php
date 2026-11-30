<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\OrderStatus;
use App\Enums\RevenueStatusGroup;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Admin\DashboardHelpers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard summary — revenue, orders, customers, products, stock.
 *
 * All five metric groups are queried in one pass where possible; the two
 * customers groups use a simple `whereDate BETWEEN` which the users index
 * serves efficiently.
 *
 * Raw values are returned; the controller formats `avg_order_value` as a
 * human-readable amount and the frontend adds % deltas from the previous
 * period.
 */
final class DashboardSummaryService
{
    public function __construct(
        private readonly DashboardHelpers $helpers,
    ) {}

    /**
     * Summary metrics for the given range.
     *
     * @return array{
     *   revenue: int,
     *   refunded_total: int,
     *   orders_count: array<string, int>,
     *   avg_order_value: int|null,
     *   new_customers: int,
     *   customers_total: int,
     *   products: array{published: int, draft: int, trashed: int},
     *   low_stock_count: int,
     * }
     */
    public function summary(Carbon $from, Carbon $to): array
    {
        $statuses = RevenueStatusGroup::statuses();
        $statusesForRefund = [OrderStatus::Refunded];
        $prevFrom = DashboardHelpers::previousPeriod($from, $to)[0];
        $prevTo = DashboardHelpers::previousPeriod($from, $to)[1];

        return Cache::store()->remember(
            DashboardHelpers::cacheKey('summary', 0, $from, $to),
            DashboardHelpers::CACHE_TTL_SECONDS,
            fn (): array => $this->query($from, $to, $prevFrom, $prevTo, $statuses, $statusesForRefund),
        );
    }

    /**
     * @return array{
     *   revenue: int,
     *   refunded_total: int,
     *   orders_count: array<string, int>,
     *   avg_order_value: int|null,
     *   new_customers: int,
     *   customers_total: int,
     *   products: array{published: int, draft: int, trashed: int},
     *   low_stock_count: int,
     * }
     */
    private function query(
        Carbon $from,
        Carbon $to,
        Carbon $prevFrom,
        Carbon $prevTo,
        array $statuses,
        array $statusForRefund,
    ): array {
        $statusValues = array_map(fn (OrderStatus $s) => $s->value, $statuses);
        $refundValues = array_map(fn (OrderStatus $s) => $s->value, $statusForRefund);

        // Revenue for current and previous periods — uses (status, paid_at)
        // on orders, which the dashboard migration covers.
        [$revenue, $prevRevenue] = $this->revenueForPeriods($from, $to, $prevFrom, $prevTo, $statusValues);

        // Refunded totals — uses the same index (status, paid_at) with refunded status
        [$refundedTotal, $prevRefunded] = $this->refundedForPeriods($from, $to, $prevFrom, $prevTo, $refundValues);

        // Order counts per status bucket — uses (status, placed_at) index
        $ordersCount = $this->orderCounts($from, $to);
        $prevOrdersCount = $this->orderCounts($prevFrom, $prevTo);

        // Avg order value = revenue / paid-or-later order count
        $paidOrderCount = $ordersCount['paid'] ?? 0;
        $avgOrderValue = $paidOrderCount > 0 ? (int) floor($revenue / $paidOrderCount) : null;

        // Customers — users index covers (created_at)
        $newCustomers = (int) User::query()
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString())
            ->count();

        $customersTotal = (int) User::query()->where('role', 'customer')->count();

        // Products by status
        $products = $this->productCounts();

        // Low-stock variants — no index needed; threshold is runtime
        $lowStockThreshold = config('shop.inventory.low_stock_threshold', 5);
        $lowStockCount = (int) ProductVariant::query()
            ->where('is_active', true)
            ->whereRaw('stock - COALESCE(reserved, 0) <= ?', [$lowStockThreshold])
            ->count();

        $netRevenue = max(0, $revenue - $refundedTotal);
        $prevNetRevenue = max(0, $prevRevenue - $prevRefunded);

        return [
            'revenue' => $revenue,
            'revenue_prev' => $prevRevenue,
            'net_revenue' => $netRevenue,
            'net_revenue_prev' => $prevNetRevenue,
            'refunded_total' => $refundedTotal,
            'refunded_total_prev' => $prevRefunded,
            'orders_count' => $ordersCount,
            'orders_count_prev' => $prevOrdersCount,
            'avg_order_value' => $avgOrderValue,
            'new_customers' => $newCustomers,
            'new_customers_prev' => $this->customerPeriodCount($prevFrom, $prevTo),
            'customers_total' => $customersTotal,
            'products' => $products,
            'low_stock_count' => $lowStockCount,
        ];
    }

    /**
     * @return array{int, int} current and previous period revenue
     */
    private function revenueForPeriods(
        Carbon $from,
        Carbon $to,
        Carbon $prevFrom,
        Carbon $prevTo,
        array $statusValues,
    ): array {
        $current = (int) DB::table('orders')
            ->whereIn('status', $statusValues)
            ->whereBetween('paid_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->sum('grand_total');

        $previous = (int) DB::table('orders')
            ->whereIn('status', $statusValues)
            ->whereBetween('paid_at', [$prevFrom->toDateTimeString(), $prevTo->toDateTimeString()])
            ->sum('grand_total');

        return [$current, $previous];
    }

    /**
     * @return array{int, int} current and previous period refunded total
     */
    private function refundedForPeriods(
        Carbon $from,
        Carbon $to,
        Carbon $prevFrom,
        Carbon $prevTo,
        array $refundValues,
    ): array {
        // Succeeded refunds from the refunds table
        $currentTable = (int) DB::table('refunds')
            ->where('status', 'succeeded')
            ->whereBetween('succeeded_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->sum('amount');

        $previousTable = (int) DB::table('refunds')
            ->where('status', 'succeeded')
            ->whereBetween('succeeded_at', [$prevFrom->toDateTimeString(), $prevTo->toDateTimeString()])
            ->sum('amount');

        // Also legacy orders with status = refunded
        $currentLegacy = (int) DB::table('orders')
            ->whereIn('status', $refundValues)
            ->whereBetween('paid_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->sum('grand_total');

        $previousLegacy = (int) DB::table('orders')
            ->whereIn('status', $refundValues)
            ->whereBetween('paid_at', [$prevFrom->toDateTimeString(), $prevTo->toDateTimeString()])
            ->sum('grand_total');

        $current = max($currentTable, $currentLegacy);
        $previous = max($previousTable, $previousLegacy);

        return [$current, $previous];
    }

    /**
     * Order count per status, including a 'paid' aggregate for avg_order_value.
     *
     * @return array<string, int>
     */
    private function orderCounts(Carbon $from, Carbon $to): array
    {
        $statuses = RevenueStatusGroup::statuses();
        $paidStatuses = array_map(fn (OrderStatus $s) => $s->value, $statuses);

        $rows = DB::table('orders')
            ->whereBetween('placed_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->status] = (int) $row->count;
        }

        $counts['paid'] = (int) DB::table('orders')
            ->whereIn('status', $paidStatuses)
            ->whereBetween('placed_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->count();

        return $counts;
    }

    /**
     * New customers in the previous (comparable) period.
     */
    private function customerPeriodCount(Carbon $from, Carbon $to): int
    {
        return (int) User::query()
            ->where('role', 'customer')
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString())
            ->count();
    }

    /**
     * @return array{published: int, draft: int, trashed: int}
     */
    private function productCounts(): array
    {
        return [
            'published' => (int) Product::query()->published()->count(),
            'draft' => (int) Product::query()->where('status', \App\Enums\ProductStatus::Draft)->count(),
            'trashed' => (int) Product::query()->onlyTrashed()->count(),
        ];
    }
}
