<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteProduct;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/products/{product}
 *
 * 200 with null data once the product is gone.
 */
final class DestroyProductController extends Controller
{
    public function __invoke(Product $product, DeleteProduct $deleteProduct): JsonResponse
    {
        $deleteProduct->execute($product);

        return ApiResponse::success(null);
    }
}
