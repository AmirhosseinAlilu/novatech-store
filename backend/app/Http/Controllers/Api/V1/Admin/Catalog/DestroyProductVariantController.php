<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteProductVariant;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/products/{product}/variants/{variant}
 *
 * 200 with null data once the variant is gone.
 */
final class DestroyProductVariantController extends Controller
{
    public function __invoke(Product $product, ProductVariant $variant, DeleteProductVariant $deleteProductVariant): JsonResponse
    {
        $deleteProductVariant->execute($variant);

        return ApiResponse::success(null);
    }
}
