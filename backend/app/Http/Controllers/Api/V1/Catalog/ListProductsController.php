<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Actions\Catalog\ListProducts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListProductsRequest;
use App\Http\Resources\ProductCardResource;
use App\Jobs\LogSearchTerm;
use App\Services\Catalog\SearchEngineManager;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/products
 *
 * The public catalogue listing: which products a customer may see, in what
 * order, filtered the way the storefront's sidebar lets them.
 *
 * Everything about which products exist and in what order lives in
 * ListProducts; this controller's whole job is to hand it validated input and
 * wrap the result in the envelope. A public caller cannot influence
 * visibility — there is no `status` filter here, and only `active` products
 * are ever reachable whatever the request says.
 *
 * Search logging is the one side effect: the first page of a `q` of at least
 * two characters queues a LogSearchTerm so the popular-terms list and the
 * caller's history stay current. Later pages do not re-count — a customer
 * paging through results is one search, not several.
 */
final class ListProductsController extends Controller
{
    public function __invoke(
        ListProductsRequest $request,
        ListProducts $listProducts,
        SearchEngineManager $searchManager
    ): JsonResponse {
        $validated = $request->validated();
        $isSearch = ! empty($validated['q']);

        if ($isSearch) {
            $page = $listProducts->execute($validated);

            if ((int) ($validated['page'] ?? 1) === 1) {
                LogSearchTerm::dispatch((string) $validated['q'], $request->user()?->id, (int) $page->total());
            }

            $meta = ApiResponse::paginationMeta($page);

            if ($listProducts->isTotalCapped()) {
                $meta['total_capped'] = true;
            }

            if ($request->user()?->hasPermission('search.view')) {
                $meta['search_engine'] = $searchManager->getActiveEngineName();
            }

            return ApiResponse::success(
                ProductCardResource::collection($page),
                $meta,
            );
        }

        // Cache pre-resolved card arrays for non-search storefront listings so
        // warm requests skip Eloquent unserialization and resource loops.
        $payload = CacheVersion::remember('catalog', $listProducts->httpCacheKey($validated), function () use ($listProducts, $validated, $request): array {
            $page = $listProducts->executeUncached($validated);
            $meta = ApiResponse::paginationMeta($page);

            if ($listProducts->isTotalCapped()) {
                $meta['total_capped'] = true;
            }

            return [
                'data' => ProductCardResource::collection($page)->resolve($request),
                'meta' => $meta,
            ];
        });

        $meta = $payload['meta'];
        if ($request->user()?->hasPermission('search.view')) {
            $meta['search_engine'] = $searchManager->getActiveEngineName();
        }

        return ApiResponse::success($payload['data'], $meta);
    }
}
