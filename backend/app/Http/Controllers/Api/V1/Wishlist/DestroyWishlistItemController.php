<?php

namespace App\Http\Controllers\Api\V1\Wishlist;

use App\Http\Controllers\Controller;
use App\Models\Wishlist;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/wishlist/items/{product}
 *
 * Forget a saved product. Idempotent — a second delete is a no-op that
 * still answers 204.
 */
final class DestroyWishlistItemController extends Controller
{
    public function __invoke(Request $request, int $product): JsonResponse
    {
        $wishlist = $request->user()->wishlist()->first();

        if ($wishlist === null) {
            return ApiResponse::success(null, [], 204);
        }

        $wishlist->items()->where('product_id', $product)->delete();

        return ApiResponse::success(null, [], 204);
    }
}
