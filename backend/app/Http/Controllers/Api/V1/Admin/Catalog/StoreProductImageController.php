<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UploadProductImage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductImageRequest;
use App\Http\Resources\ProductImageResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/products/{product}/images
 *
 * 201 with the new image.
 */
final class StoreProductImageController extends Controller
{
    public function __invoke(StoreProductImageRequest $request, Product $product, UploadProductImage $uploadProductImage): JsonResponse
    {
        // Resolved here rather than left to the Action: `variant_id` decides
        // which gallery the file joins, and dropping it would quietly file a
        // variant's shot in the product's own gallery instead. The rule has
        // already checked that the variant belongs to this product; scoping the
        // lookup as well means the Action cannot be handed another product's.
        $variant = $request->filled('variant_id')
            ? $product->variants()->findOrFail($request->integer('variant_id'))
            : null;

        $image = $uploadProductImage->execute(
            $product,
            $request->file('image'),
            $request->safe()->except(['image', 'variant_id']),
            $variant,
        );

        return ApiResponse::created(new ProductImageResource($image));
    }
}
