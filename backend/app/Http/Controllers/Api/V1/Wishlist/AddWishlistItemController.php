<?php

namespace App\Http\Controllers\Api\V1\Wishlist;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Wishlist;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/wishlist/items
 *
 * Save a product. The add is idempotent — a second click is a no-op that
 * still answers 200, not a duplicate row or a 422, because the unique index
 * on (wishlist_id, product_id) is the dedup key rather than a check the
 * client has to make.
 */
final class AddWishlistItemController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'min:1', Rule::exists('products', 'id')],
        ]);

        $product = Product::query()->findOrFail($validated['product_id']);

        if ($product->status->value !== 'active' || $product->deleted_at !== null) {
            return ApiResponse::error('unavailable', 'This product is currently unavailable.', 422, 'product_id');
        }

        $wishlist = $request->user()->wishlist()->first() ?? Wishlist::create(['user_id' => $request->user()->id]);

        $wishlist->items()->firstOrCreate(['product_id' => $product->id]);

        return ApiResponse::success(['product_ids' => $wishlist->items()->pluck('product_id')->all()], [], 201);
    }
}
