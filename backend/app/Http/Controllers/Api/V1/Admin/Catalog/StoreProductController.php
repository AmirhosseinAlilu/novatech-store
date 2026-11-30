<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\CreateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Resources\ProductResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/products
 *
 * 201 with the new product, its relations loaded.
 *
 * The variant relations are loaded one level deeper than they look, and for the
 * same reason ShowProductController does it: the admin who just wrote "M / Red"
 * onto a variant has to be able to see it in the response. `variants` alone
 * would return two variants that look identical apart from their SKUs.
 */
final class StoreProductController extends Controller
{
    public function __invoke(StoreProductRequest $request, CreateProduct $createProduct): JsonResponse
    {
        $product = $createProduct->execute($request->validated());
        $product->load([
            'brand',
            'categories',
            'variants.attributeValues.attribute',
            'images',
            'attributes',
            'descriptiveValues.attribute',
        ]);

        return ApiResponse::created(new ProductResource($product));
    }
}
