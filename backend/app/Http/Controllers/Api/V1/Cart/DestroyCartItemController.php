<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/cart/items/{variant}
 *
 * Remove a line from the caller's cart. The id is the variant's, not the
 * line's, so a caller cannot reach into someone else's cart.
 *
 * The endpoint is idempotent — a second delete of the same variant is a
 * no-op that still answers 204, not a 404 for a line that was already gone.
 */
final class DestroyCartItemController extends Controller
{
    public function __invoke(Request $request, int $variant): JsonResponse
    {
        $cart = $request->user()->cart()->first();

        if ($cart === null) {
            return ApiResponse::success(null, [], 204);
        }

        $cart->items()->where('variant_id', $variant)->delete();
        $cart->touchActivity();

        return ApiResponse::success(null, [], 204);
    }
}
