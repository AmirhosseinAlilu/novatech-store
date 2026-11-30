<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateProductVariant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateProductVariantRequest;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/products/{product}/variants/{variant}
 *
 * 200 with the updated variant, its attribute values loaded.
 */
final class UpdateProductVariantController extends Controller
{
    public function __invoke(UpdateProductVariantRequest $request, Product $product, ProductVariant $variant, UpdateProductVariant $updateProductVariant): JsonResponse
    {
        $variant = $updateProductVariant->execute($variant, $request->validated());
        $variant->load('attributeValues');

        return ApiResponse::success(new ProductVariantResource($variant));
    }
}
