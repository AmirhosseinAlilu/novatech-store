<?php

namespace App\Http\Controllers\Api\V1\Wishlist;

use App\Actions\Cart\AddToCart;
use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\Wishlist;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/wishlist/items/{product}/move-to-cart
 *
 * Move a saved product to the cart. The wishlist row is removed only after
 * the cart add succeeds — a cart that refuses the add does not orphan the
 * wishlist item, and a successful move does not leave the product saved
 * twice.
 *
 * A product with exactly one buyable variant adds it automatically; a
 * multi-variant product must name one with `variant_id`, because the
 * customer has to pick a size or colour before the cart can price it.
 */
final class MoveToCartController extends Controller
{
    public function __invoke(Request $request, int $product, AddToCart $addToCart): JsonResponse
    {
        $wishlist = $request->user()->wishlist()->first();

        if ($wishlist === null) {
            abort(404);
        }

        $item = $wishlist->items()->where('product_id', $product)->first();
        if ($item === null) {
            abort(404);
        }

        $productModel = $item->product;

        $variantId = $request->input('variant_id');
        $quantity = (int) ($request->input('quantity') ?? 1);

        if ($variantId === null) {
            // Pick the variant when the product has exactly one that is
            // buyable; otherwise the caller has to choose.
            $candidates = $productModel->variants()
                ->where('is_active', true)
                ->get(['id']);

            if ($candidates->count() === 1) {
                $variantId = $candidates->first()->id;
            } else {
                return ApiResponse::error('variant_required', 'Please select a product variant.', 422, 'variant_id');
            }
        }

        $variant = ProductVariant::query()->findOrFail($variantId);

        return DB::transaction(function () use ($request, $item, $variant, $quantity, $addToCart): JsonResponse {
            try {
                $addToCart->execute($request->user(), [
                    'variant_id' => $variant->id,
                    'quantity' => $quantity,
                ]);
            } catch (ValidationException $e) {
                return ApiResponse::error('insufficient_stock', $e->getMessage(), 409, 'variant_id');
            }

            $item->delete();

            return ApiResponse::success(null, [], 204);
        });
    }
}
