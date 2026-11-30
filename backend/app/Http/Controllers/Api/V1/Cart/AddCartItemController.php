<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Actions\Cart\AddToCart;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Services\Cart\CartPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/cart/items
 *
 * Put a variant in the caller's cart. The cart is created lazily on the first
 * add; a `price` field in the body is ignored because the backend is the
 * only source of truth for what a variant costs.
 *
 * Adding an existing variant increments its quantity through the unique
 * index's violation path — a double-add is an increment, not a duplicate
 * row, so the endpoint is safe to retry.
 */
final class AddCartItemController extends Controller
{
    public function __invoke(AddCartItemRequest $request, AddToCart $addToCart, CartPricingService $pricing): JsonResponse
    {
        $item = $addToCart->execute($request->user(), $request->validated());

        // Refresh the relation — the cart may have been created inside the
        // action and the cached relation would still be null.
        $cart = $request->user()->cart()->first();
        $lines = $cart->items()
            ->with('variant.product.brand', 'variant.product.primaryImage', 'variant.attributeValues.attribute')
            ->get()
            ->map(fn ($item): array => [
                'variant' => $item->variant,
                'quantity' => $item->quantity,
                'price_at_add' => $item->price_at_add,
            ]);

        return ApiResponse::success($pricing->build($lines), [], 201);
    }
}
