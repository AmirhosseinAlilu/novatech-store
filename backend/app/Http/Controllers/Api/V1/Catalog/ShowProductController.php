<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductDetailResource;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/products/{slug}
 *
 * The product detail page. Only `active` products are served — a draft or an
 * archived slug answers 404, so an unpublished product's numeric id tells a
 * stranger nothing. The lookup is by slug, not id, the way a customer shares
 * a link.
 *
 * Caches the resolved product payload under the versioned 'catalog' cache namespace.
 */
final class ShowProductController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $cached = CacheVersion::remember('catalog', "product:detail:{$slug}", function () use ($slug): ?array {
            $product = Product::query()
                ->published()
                ->with([
                    'brand:id,name,slug',
                    'categories:id,name,slug,parent_id',
                    'primaryImage',
                    'images' => fn ($q) => $q->whereNull('variant_id')->orderBy('position'),
                    'variants' => fn ($q) => $q->where('is_active', true)
                        ->with(['attributeValues.attribute', 'images']),
                    'attributes.values',
                    'descriptiveValues.attribute',
                ])
                ->where('slug', $slug)
                ->first();

            if ($product === null) {
                return null;
            }

            return (new ProductDetailResource($product))->resolve();
        });

        if ($cached === null) {
            abort(404);
        }

        return ApiResponse::success($cached);
    }
}
