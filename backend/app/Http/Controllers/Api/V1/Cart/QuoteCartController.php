<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Services\Cart\CartPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/cart/quote
 *
 * A stateless priced preview — what a guest cart would cost. Nothing is
 * written, nothing is persisted, so a guest can price their basket without
 * the API knowing who they are.
 *
 * Unknown or inactive variants are reported as lines with a blocking issue
 * rather than failing the request, because a guest cart that names a
 * deleted product should still show its other items with prices.
 */
final class QuoteCartController extends Controller
{
    public function __invoke(Request $request, CartPricingService $pricing): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'max:50'],
            'items.*.variant_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('shop.cart.max_quantity_per_line')],
        ]);

        $variants = ProductVariant::query()
            ->with('product.brand', 'product.primaryImage', 'attributeValues.attribute')
            ->whereIn('id', collect($validated['items'])->pluck('variant_id'))
            ->get()
            ->keyBy('id');

        $lines = collect($validated['items'])
            ->groupBy('variant_id')
            ->map(function (\Illuminate\Support\Collection $group) use ($variants): array {
                $variantId = (int) $group[0]['variant_id'];
                $variant = $variants->get($variantId);

                if ($variant === null) {
                    return [
                        'variant' => new ProductVariant(['id' => $variantId]),
                        'quantity' => collect($group)->max('quantity'),
                    ];
                }

                return [
                    'variant' => $variant,
                    'quantity' => collect($group)->max('quantity'),
                ];
            })
            ->values()
            ->all();

        return ApiResponse::success($pricing->build($lines));
    }
}
