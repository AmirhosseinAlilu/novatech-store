<?php

namespace App\Http\Controllers\Api\V1\Wishlist;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCardResource;
use App\Models\WishlistItem;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/wishlist
 *
 * The caller's saved products — paginated, published only. A wishlist item
 * whose product is unpublished or deleted stays in the row but does not
 * reach the list, so the storefront never resurrects a dead product.
 */
final class ListWishlistController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $wishlist = $request->user()->wishlist()->first();

        if ($wishlist === null) {
            return ApiResponse::success(ProductCardResource::collection(collect()), [
                'current_page' => 1,
                'per_page' => 24,
                'total' => 0,
                'last_page' => 1,
            ]);
        }

        $items = $wishlist->items()
            ->whereHas('product', fn ($q) => $q->published())
            ->with('product.brand', 'product.primaryImage', 'product.categories')
            ->paginate(24);

        return ApiResponse::success(
            ProductCardResource::collection($items->pluck('product')),
            \App\Support\ApiResponse::paginationMeta($items),
        );

        return ApiResponse::success(
            ProductCardResource::collection($items->pluck('product')),
            \App\Support\ApiResponse::paginationMeta($items),
        );
    }
}
