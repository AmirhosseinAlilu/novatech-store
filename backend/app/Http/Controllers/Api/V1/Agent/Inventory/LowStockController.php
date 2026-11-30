<?php

namespace App\Http\Controllers\Api\V1\Agent\Inventory;

use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LowStockController
{
    /**
     * GET /api/v1/agent/inventory/low-stock
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'threshold' => ['nullable', 'integer', 'min:1', 'max:50'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $threshold = (int) ($validated['threshold'] ?? 5);
        $limit = min((int) ($validated['limit'] ?? 10), 25);

        $variants = ProductVariant::query()
            ->where('is_active', true)
            ->whereRaw('(stock - reserved) <= ?', [$threshold])
            ->with('product')
            ->orderByRaw('(stock - reserved) ASC')
            ->limit($limit)
            ->get()
            ->map(function (ProductVariant $variant) use ($threshold) {
                $available = max(0, $variant->stock - $variant->reserved);
                return [
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'name' => $variant->name,
                    'product_id' => $variant->product_id,
                    'product_name' => $variant->product?->name ?? '',
                    'product_slug' => $variant->product?->slug ?? '',
                    'stock' => $variant->stock,
                    'reserved' => $variant->reserved,
                    'available_stock' => $available,
                    'threshold' => $threshold,
                ];
            });

        return ApiResponse::success([
            'items' => $variants,
            'count' => $variants->count(),
            'threshold' => $threshold,
        ]);
    }
}
