<?php

namespace App\Http\Controllers\Api\V1\Agent\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowProductController
{
    /**
     * GET /api/v1/agent/products/{id_or_slug}
     */
    public function __invoke(Request $request, string $idOrSlug): JsonResponse
    {
        $product = Product::query()
            ->where(function ($q) use ($idOrSlug) {
                if (is_numeric($idOrSlug)) {
                    $q->where('id', (int) $idOrSlug);
                } else {
                    $q->where('slug', $idOrSlug);
                }
            })
            ->where('status', \App\Enums\ProductStatus::Active->value)
            ->with(['brand', 'categories', 'variants'])
            ->first();

        if (! $product) {
            return ApiResponse::error('PRODUCT_NOT_FOUND', __('Product not found.'), 404);
        }

        $variants = $product->variants->map(function (ProductVariant $variant) {
            $available = max(0, $variant->stock - $variant->reserved);
            return [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'name' => $variant->name,
                'price' => (int) $variant->price_cents,
                'compare_price' => $variant->compare_price_cents ? (int) $variant->compare_price_cents : null,
                'currency' => 'USD',
                'is_default' => (bool) $variant->is_default,
                'is_active' => (bool) $variant->is_active,
                'stock' => $available,
                'is_available' => $variant->is_active && $available > 0,
            ];
        });

        return ApiResponse::success([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'summary' => $product->short_description,
                'currency' => 'USD',
                'brand' => $product->brand ? [
                    'id' => $product->brand->id,
                    'name' => $product->brand->name,
                ] : null,
                'categories' => $product->categories->map(fn ($cat) => [
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'slug' => $cat->slug,
                ]),
                'variants' => $variants,
                'is_in_stock' => (bool) $product->is_in_stock,
                'rating_avg' => $product->rating_avg,
                'rating_count' => $product->rating_count,
            ],
        ]);
    }
}
