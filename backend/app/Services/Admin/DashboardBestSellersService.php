<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\RevenueStatusGroup;
use App\Support\Admin\DashboardHelpers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Best-selling products by quantity and revenue in the given range.
 *
 * Pulls from `order_items` so bundle sales are attributed to the individual
 * product/variant. Uses the (status, paid_at) index on orders via the
 * whereIn(subquery) pattern — fast for any order volume.
 */
final class DashboardBestSellersService
{
    public function __construct(
        private readonly DashboardHelpers $helpers,
    ) {}

    /**
     * @param  int  $limit  max results (≤ 20)
     * @return list<array{
     *   product_id: int,
     *   product_name: string,
     *   quantity: int,
     *   revenue: int
     * }>
     */
    public function bestSellers(Carbon $from, Carbon $to, int $limit = 10): array
    {
        $limit = min(max(1, $limit), 20); // enforce 1–20

        return Cache::store()->remember(
            "admin:best-sellers:user:0:from:{$from->toDateString()}:to:{$to->toDateString()}:limit:{$limit}",
            DashboardHelpers::CACHE_TTL_SECONDS,
            fn (): array => $this->query($from, $to, $limit),
        );
    }

    /**
     * @return list<array{product_id: int, product_name: string, quantity: int, revenue: int}>
     */
    private function query(Carbon $from, Carbon $to, int $limit): array
    {
        $statuses = RevenueStatusGroup::statuses();
        $statusValues = array_map(fn ($s) => $s->value, $statuses);

        $paidOrders = DB::table('orders')
            ->whereIn('status', $statusValues)
            ->whereBetween('paid_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->select('id')
            ->get()
            ->pluck('id');

        $rows = DB::table('order_items')
            ->whereIn('order_id', $paidOrders)
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->select([
                'order_items.product_id',
                DB::raw('MAX(order_items.product_name) as product_name'),
                DB::raw('SUM(order_items.quantity) as quantity'),
                DB::raw('SUM(order_items.line_total) as revenue'),
            ])
            ->groupBy('order_items.product_id')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($row) => [
            'product_id' => (int) $row->product_id,
            'product_name' => $row->product_name,
            'quantity' => (int) $row->quantity,
            'revenue' => (int) $row->revenue,
        ])->all();
    }
}
