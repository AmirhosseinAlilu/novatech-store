<?php

namespace App\Actions\Admin\Inventory;

use App\Models\InventoryTransaction;
use App\Models\ProductVariant;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Correct a variant's physical stock count.
 *
 * `quantity` is signed: positive restocks a shelf, negative writes a damaged or
 * lost unit off. The ledger row records both before and after so the audit
 * trail can reconstruct why the count moved — a bare `stock = X` update would
 * leave the number changed and nobody accountable for it.
 *
 * `stock` is the physical count; `reserved` is untouched. Reserving for unpaid
 * orders is checkout's job — an admin adjustment never creates or releases a
 * hold, so the two columns stay meaningfully separate.
 *
 * `lockForUpdate` is load-bearing: two managers correcting the same SKU at the
 * same moment would otherwise read the same `stock` and overwrite each other's
 * ledger entry.
 */
final class AdjustStock
{
    /**
     * @return array{variant: ProductVariant, transaction: InventoryTransaction}
     */
    public function execute(ProductVariant $variant, int $quantity, ?string $reason, ?int $actorId): array
    {
        return DB::transaction(function () use ($variant, $quantity, $reason, $actorId): array {
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);

            $stockBefore = (int) $locked->stock;
            $reservedBefore = (int) $locked->reserved;

            $locked->stock = $stockBefore + $quantity;
            $locked->save();

            if ($stockBefore <= 0 && $locked->stock > 0) {
                \App\Jobs\NotifyStockAlertsJob::dispatch($locked->product_id, $locked->id)->afterCommit();
            }

            $transaction = InventoryTransaction::create([
                'variant_id' => $locked->id,
                'type' => InventoryTransaction::TYPE_ADJUSTMENT,
                'quantity' => $quantity,
                'reference_type' => 'admin_adjustment',
                'reference_id' => $actorId,
                'stock_before' => $stockBefore,
                'stock_after' => $locked->stock,
                'reserved_before' => $reservedBefore,
                'reserved_after' => $reservedBefore,
            ]);

            AuditLogger::record(
                'inventory.adjusted',
                'product_variants',
                $locked->id,
                $actorId,
                [
                    'quantity' => $quantity,
                    'reason' => $reason,
                    'stock_before' => $stockBefore,
                    'stock_after' => $locked->stock,
                ],
            );

            return ['variant' => $locked, 'transaction' => $transaction];
        });
    }
}
