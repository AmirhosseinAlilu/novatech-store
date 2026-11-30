<?php

namespace App\Http\Controllers\Api\V1\Agent\Catalog;

use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SearchProductsController
{
    /**
     * GET /api/v1/agent/products/search
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:60'],
            'category_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = trim($validated['query']);
        $limit = min((int) ($validated['limit'] ?? 10), 25);
        if ($limit < 1) {
            $limit = 10;
        }

        $builder = Product::query()
            ->where('status', \App\Enums\ProductStatus::Active->value)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('slug', 'like', "%{$query}%");
            })
            ->with(['categories', 'variants'])
            ->limit($limit);

        if (! empty($validated['category_id'])) {
            $builder->whereHas('categories', fn ($q) => $q->where('categories.id', $validated['category_id']));
        }

        $products = $builder->get()->map(function (Product $product) {
            $primaryCategory = $product->categories->first();
            $defaultVariant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();

            $stockStatus = 'out_of_stock';
            if ($product->is_in_stock) {
                $totalStock = $product->variants->sum(fn ($v) => max(0, $v->stock - $v->reserved));
                $stockStatus = $totalStock <= 5 ? 'low_stock' : 'in_stock';
            }

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $defaultVariant?->sku ?? '',
                'price' => (int) $product->min_price_cents,
                'compare_at_price' => $product->compare_at_min_cents ? (int) $product->compare_at_min_cents : null,
                'currency' => 'USD',
                'stock_status' => $stockStatus,
                'primary_category' => $primaryCategory ? [
                    'id' => $primaryCategory->id,
                    'name' => $primaryCategory->name,
                    'slug' => $primaryCategory->slug,
                ] : null,
            ];
        });

        return ApiResponse::success([
            'products' => $products,
            'count' => $products->count(),
            'query' => $query,
        ]);
    }
}
