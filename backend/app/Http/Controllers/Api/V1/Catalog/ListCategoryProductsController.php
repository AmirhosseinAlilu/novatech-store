<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Actions\Catalog\ListProducts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListProductsRequest;
use App\Http\Resources\ProductCardResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/categories/{slug}/products
 *
 * The category landing page's listing — the same filterable grid as
 * /products, with the category forced from the URL instead of the query
 * string. A `?category=` param the request also sent is deliberately ignored:
 * the path segment wins so the URL stays canonical and shareable.
 *
 * The category itself is resolved once for its own 404 — a category that does
 * not exist or is inactive answers like a missing product, not like an empty
 * filter set.
 */
final class ListCategoryProductsController extends Controller
{
    public function __invoke(
        string $slug,
        ListProductsRequest $request,
        ListProducts $listProducts,
    ): JsonResponse {
        $validated = $request->validated();

        if (! empty($validated['q'])) {
            $category = Category::query()
                ->active()
                ->where('slug', $slug)
                ->firstOrFail();

            $validated['category'] = $category->slug;
            $page = $listProducts->executeUncached($validated);

            return ApiResponse::success(
                ProductCardResource::collection($page),
                ApiResponse::paginationMeta($page),
            );
        }

        $cacheFilters = array_merge($validated, ['category' => $slug]);
        $payload = CacheVersion::remember('catalog', 'cat:'.$listProducts->httpCacheKey($cacheFilters), function () use ($slug, $validated, $listProducts, $request): ?array {
            $category = Category::query()
                ->active()
                ->where('slug', $slug)
                ->first();

            if ($category === null) {
                return null;
            }

            $validated['category'] = $category->slug;
            $page = $listProducts->executeUncached($validated);

            return [
                'data' => ProductCardResource::collection($page)->resolve($request),
                'meta' => ApiResponse::paginationMeta($page),
            ];
        });

        if ($payload === null) {
            abort(404);
        }

        return ApiResponse::success($payload['data'], $payload['meta']);
    }
}
