<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\CreateProductVariant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductVariantRequest;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/products/{product}/variants
 *
 * 201 with the new variant, its attribute values loaded.
 */
final class StoreProductVariantController extends Controller
{
    public function __invoke(StoreProductVariantRequest $request, Product $product, CreateProductVariant $createProductVariant): JsonResponse
    {
        $variant = $createProductVariant->execute($product, $request->validated());
        $variant->load('attributeValues');

        return ApiResponse::created(new ProductVariantResource($variant));
    }
}
