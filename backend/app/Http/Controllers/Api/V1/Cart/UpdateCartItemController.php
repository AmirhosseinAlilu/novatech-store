<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\Cart\CartPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /api/v1/cart/items/{variant}
 *
 * Set a line's quantity — absolute, not delta. The id is the variant's, not
 * the line's, so a caller cannot name another user's cart item by guessing
 * a number.
 *
 * Quantity `0` is a 422 because zero means "delete the line" — that is the
 * DELETE endpoint's explicit job, not a PATCH's silent side effect.
 */
final class UpdateCartItemController extends Controller
{
    public function __invoke(
        UpdateCartItemRequest $request,
        int $variant,
        CartPricingService $pricing,
    ): JsonResponse {
        $cart = $request->user()->cart()->first();

        if ($cart === null) {
            abort(404);
        }

        $item = $cart->items()->where('variant_id', $variant)->first();
        if ($item === null) {
            abort(404);
        }

        $quantity = (int) $request->validated()['quantity'];
        $variantModel = $item->variant;

        $available = $this->availableQuantity($variantModel);
        if ($available !== null && $quantity > $available) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$available} unit(s) available in stock.",
            ]);
        }

        $item->quantity = $quantity;
        $item->save();
        $cart->touchActivity();

        $lines = $cart->items()
            ->with('variant.product.brand', 'variant.product.primaryImage', 'variant.attributeValues.attribute')
            ->get()
            ->map(fn ($item): array => [
                'variant' => $item->variant,
                'quantity' => $item->quantity,
                'price_at_add' => $item->price_at_add,
            ]);

        return ApiResponse::success($pricing->build($lines));
    }

    private function availableQuantity(ProductVariant $variant): ?int
    {
        if (! $variant->is_active || $variant->product->status->value !== 'active') {
            return 0;
        }

        return min($variant->stock ?? 0, config('shop.cart.max_quantity_per_line'));
    }
}
