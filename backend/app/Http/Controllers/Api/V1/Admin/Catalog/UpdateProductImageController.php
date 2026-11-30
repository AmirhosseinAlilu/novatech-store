<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateProductImage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateProductImageRequest;
use App\Http\Resources\ProductImageResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/products/{product}/images/{image}
 *
 * 200 with the updated image. The route uses scopeBindings(), so the image must
 * already belong to the product in the URL.
 */
final class UpdateProductImageController extends Controller
{
    public function __invoke(
        UpdateProductImageRequest $request,
        Product $product,
        ProductImage $image,
        UpdateProductImage $updateProductImage,
    ): JsonResponse {
        return ApiResponse::success(
            new ProductImageResource($updateProductImage->execute($image, $request->validated())),
        );
    }
}
