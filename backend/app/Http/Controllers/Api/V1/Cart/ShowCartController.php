<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Services\Cart\CartPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/cart
 *
 * The caller's own cart — one per user, created lazily when the first line
 * lands. The response is the priced payload the pricing service builds, so
 * the same code answers both "what is in my cart" and "what does this guest
 * cart cost".
 *
 * The endpoint never mutates: a stale line stays visible with its blocking
 * issue rather than being silently pruned, because the customer must see why
 * their cart is stuck, not watch it empty itself.
 */
final class ShowCartController extends Controller
{
    public function __invoke(Request $request, CartPricingService $pricing): JsonResponse
    {
        $user = $request->user();
        $cart = $user->cart()->first();

        if ($cart === null) {
            return ApiResponse::success([
                'lines' => [],
                'summary' => [
                    'lines_count' => 0,
                    'total_quantity' => 0,
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'total' => 0,
                    'has_blocking_issues' => false,
                ],
            ]);
        }

        $lines = $cart->items()
            ->with('variant.product.brand', 'variant.product.primaryImage', 'variant.attributeValues.attribute')
            ->get()
            ->map(fn (CartItem $item): array => [
                'variant' => $item->variant,
                'quantity' => $item->quantity,
                'price_at_add' => $item->price_at_add,
            ]);

        return ApiResponse::success($pricing->build($lines));
    }
}
