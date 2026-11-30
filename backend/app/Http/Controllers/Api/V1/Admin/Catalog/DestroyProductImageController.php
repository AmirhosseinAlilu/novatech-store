<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteProductImage;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/products/{product}/images/{image}
 *
 * 200 with null data once the image is gone.
 */
final class DestroyProductImageController extends Controller
{
    public function __invoke(Product $product, ProductImage $image, DeleteProductImage $deleteProductImage): JsonResponse
    {
        $deleteProductImage->execute($image);

        return ApiResponse::success(null);
    }
}
