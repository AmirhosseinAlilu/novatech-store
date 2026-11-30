<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/products/{product}
 *
 * The management detail — the same full payload a storefront detail page uses,
 * but served to the admin edit screen. The response deliberately reuses
 * `ProductResource` so an admin and a customer see the same shape: there is one
 * product schema to keep honest, not two.
 */
final class ShowProductController extends Controller
{
    public function __invoke(Product $product): JsonResponse
    {
        $product->load([
            'brand',
            'categories',
            'variants.attributeValues.attribute',
            'images',
            'attributes',
            'descriptiveValues.attribute',
        ]);

        return ApiResponse::success(new ProductResource($product));
    }
}
