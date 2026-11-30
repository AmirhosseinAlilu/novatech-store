<?php

namespace App\Http\Controllers\Api\V1\Wishlist;

use App\Http\Controllers\Controller;
use App\Models\WishlistItem;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/wishlist/ids
 *
 * The lightweight heart state — just the product ids, so a listing can mark
 * a heart without hydrating every wishlist row. Used by the card's heart
 * button, not the list page.
 */
final class ListWishlistIdsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $wishlist = $request->user()->wishlist()->first();

        if ($wishlist === null) {
            return ApiResponse::success(['product_ids' => []]);
        }

        return ApiResponse::success([
            'product_ids' => $wishlist->items()->pluck('product_id')->all(),
        ]);
    }
}
