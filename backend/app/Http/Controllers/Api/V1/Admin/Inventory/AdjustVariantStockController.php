<?php

namespace App\Http\Controllers\Api\V1\Admin\Inventory;

use App\Actions\Admin\Inventory\AdjustStock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Inventory\AdjustStockRequest;
use App\Http\Resources\ProductVariantResource;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PATCH /api/v1/admin/variants/{variant}/stock
 *
 * The physical-stock correction an inventory manager reaches for. `stock` is
 * adjusted; `reserved` is untouched — holds belong to checkout, not a manager's
 * keyboard.
 */
final class AdjustVariantStockController extends Controller
{
    public function __invoke(AdjustStockRequest $request, ProductVariant $variant, AdjustStock $adjust): JsonResponse
    {
        $validated = $request->validated();
        $actorId = $request->user()?->id;

        ['variant' => $updated] = $adjust->execute(
            $variant,
            (int) $validated['quantity'],
            $validated['reason'] ?? null,
            $actorId,
        );

        // The management response is honest about the physical count — the
        // public variant resource deliberately caps the number a shopper sees.
        return ApiResponse::success([
            'id' => $updated->id,
            'product_id' => $updated->product_id,
            'sku' => $updated->sku,
            'stock' => $updated->stock,
            'reserved' => $updated->reserved,
            'available' => $updated->availableStock(),
            'updated_at' => $updated->updated_at?->toISOString(),
        ]);
    }
}
