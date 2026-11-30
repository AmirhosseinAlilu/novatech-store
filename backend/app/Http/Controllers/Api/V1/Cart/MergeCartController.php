<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Actions\Cart\MergeGuestCart;
use App\Http\Controllers\Controller;
use App\Services\Cart\CartPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/cart/merge
 *
 * Fold a guest cart into the caller's own. The merge is idempotent — the
 * same guest lines merged twice produce the same cart, never doubled
 * quantities — so a retried login or a second tab cannot corrupt the cart.
 *
 * A line that cannot merge is reported in `meta.rejected` rather than
 * killing the request, so the customer keeps what merged.
 */
final class MergeCartController extends Controller
{
    public function __invoke(Request $request, MergeGuestCart $merge, CartPricingService $pricing): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:50'],
            'items.*.variant_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('shop.cart.max_quantity_per_line')],
        ]);

        // Collapse duplicate variant ids — a guest list can name the same
        // variant twice, and only the highest quantity wins.
        $collapsed = collect($validated['items'])
            ->groupBy('variant_id')
            ->map(fn (\Illuminate\Support\Collection $group): array => [
                'variant_id' => (int) $group->first()['variant_id'],
                'quantity' => $group->max('quantity'),
            ])
            ->values()
            ->all();

        $report = $merge->execute($request->user(), $collapsed);

        $cart = $request->user()->cart()->first();
        $lines = $cart->items()
            ->with('variant.product.brand', 'variant.product.primaryImage', 'variant.attributeValues.attribute')
            ->get()
            ->map(fn ($item): array => [
                'variant' => $item->variant,
                'quantity' => $item->quantity,
                'price_at_add' => $item->price_at_add,
            ]);

        return ApiResponse::success($pricing->build($lines), [
            'merge' => $report,
        ]);
    }
}
