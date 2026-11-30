<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Enums\OrderStatus;
use App\Enums\OrderStatusGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderListItemResource;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * GET /api/v1/orders
 *
 * The caller's own orders, paginated and filterable by the status buckets
 * the customer understands.
 */
final class ListOrdersController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $status = $request->query('status', 'all');
        $group = OrderStatusGroup::tryFrom($status);

        if ($group === null) {
            return ApiResponse::error('invalid_status', 'Invalid order status.', 422);
        }

        $query = Order::query()
            ->where('user_id', $user->id)
            ->withCount('items')
            ->with(['items' => fn ($q) => $q->select('order_id', 'product_name', 'image_path')->limit(3)]);

        if ($group !== OrderStatusGroup::All) {
            $query->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, $group->statuses()));
        }

        // Order-number search — the customer types the number they got in the
        // confirmation; normalise digits and case so any keyboard produces
        // the same result.
        $q = $this->normaliseOrderNumber((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where('number', 'like', $q.'%');
        }

        $perPage = min(
            max(1, (int) $request->query('per_page', config('shop.orders.per_page_default', 10))),
            (int) config('shop.orders.per_page_max', 50),
        );

        $orders = $query
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        // One grouped query answers every tab's count — the list payload
        // itself is not the place to run seven separate counts.
        $counts = Order::query()
            ->where('user_id', $user->id)
            ->select('status', DB::raw('count(*) as n'))
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();

        return ApiResponse::success(
            OrderListItemResource::collection($orders),
            array_merge(
                ApiResponse::paginationMeta($orders),
                ['counts' => $this->groupCounts($counts)],
            ),
        );
    }

    /**
     * Fold Unicode digits to ASCII Latin; casing is normalised to the
     * uppercase format `orders.number` is stored in.
     */
    private function normaliseOrderNumber(string $raw): string
    {
        $folded = TextNormalizer::digitsToLatin($raw);

        return mb_strtoupper(Str::limit(trim($folded), 20, ''));
    }

    /**
     * @param array<string, int> $counts
     */
    private function groupCounts(array $counts): array
    {
        $out = ['all' => array_sum($counts)];

        foreach (OrderStatusGroup::cases() as $group) {
            if ($group === OrderStatusGroup::All) {
                continue;
            }
            $out[$group->value] = array_sum(
                array_map(
                    fn (OrderStatus $s) => $counts[$s->value] ?? 0,
                    $group->statuses(),
                ),
            );
        }

        return $out;
    }
}
