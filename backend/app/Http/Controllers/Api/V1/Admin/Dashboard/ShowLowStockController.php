<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/dashboard/low-stock — variants near or past the threshold.
 *
 * Permission `dashboard.view`. A variant is "low" when `available` is at or
 * below `inventory.low_stock_threshold` — `available = stock − reserved`
 * (ADR-004), product still published.
 */
final class ShowLowStockController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $threshold = (int) config('shop.inventory.low_stock_threshold', 5);

        $variants = ProductVariant::query()
            ->active()
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->where('products.status', \App\Enums\ProductStatus::Active)
            ->whereRaw('product_variants.stock - COALESCE(product_variants.reserved, 0) <= ?', [$threshold])
            ->orderByRaw('product_variants.stock - COALESCE(product_variants.reserved, 0)')
            ->withTrashed() // products used in orders are never hard-deleted
            ->take(20)
            ->get(['product_variants.id', 'product_variants.sku', 'product_variants.stock', 'product_variants.reserved', 'products.name', 'products.id as product_id']);

        return ApiResponse::success($variants->map(fn (ProductVariant $variant): array => [
            'variant_id' => $variant->id,
            'product_id' => $variant->product_id,
            'sku' => $variant->sku,
            'product_name' => $variant->name,
            'stock' => (int) $variant->stock,
            'reserved' => (int) $variant->reserved,
            'available' => $variant->availableStock(),
            'threshold' => $threshold,
        ])->all());
    }
}
