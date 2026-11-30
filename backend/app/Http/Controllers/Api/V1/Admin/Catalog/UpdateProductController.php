<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/products/{product}
 *
 * 200 with the updated product, its relations loaded.
 *
 * The nested loads mirror StoreProductController — see the note there.
 */
final class UpdateProductController extends Controller
{
    public function __invoke(UpdateProductRequest $request, Product $product, UpdateProduct $updateProduct): JsonResponse
    {
        $product = $updateProduct->execute($product, $request->validated());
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
