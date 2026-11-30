<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCardResource;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/products/{slug}/related
 *
 * Other products in the same category, capped at 12, the product itself
 * excluded.
 *
 * Caches the resolved related products list under the versioned 'catalog' cache namespace.
 */
final class ListRelatedProductsController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $cached = CacheVersion::remember('catalog', "products:related:{$slug}", function () use ($slug): ?array {
            $product = Product::query()
                ->published()
                ->with('categories:id')
                ->where('slug', $slug)
                ->first();

            if ($product === null) {
                return null;
            }

            $categoryIds = $product->categories->pluck('id');

            if ($categoryIds->isEmpty()) {
                return [];
            }

            $related = Product::query()
                ->published()
                ->where('products.id', '!=', $product->id)
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
                ->with(['brand:id,name,slug', 'categories:id,name,slug,parent_id', 'primaryImage'])
                ->orderByDesc('is_featured')
                ->orderByDesc('published_at')
                ->orderBy('id')
                ->limit(12)
                ->get();

            return ProductCardResource::collection($related)->resolve();
        });

        if ($cached === null) {
            abort(404);
        }

        return ApiResponse::success($cached);
    }
}
