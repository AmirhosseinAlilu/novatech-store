<?php

namespace App\Services\Inventory;

use App\Models\InventoryTransaction;
use App\Models\Orders\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * The stock ledger — every movement of a variant's count.
 *
 * `stock` is what the variant physically has; `reserved` is what unpaid
 * orders are holding; `available = stock − reserved` is the answer to
 * "can this be bought". Every change goes through one of three verbs:
 *
 *   reserve — hold stock for an order (`reserved += qty`)
 *   release — give it back (`reserved −= qty`)
 *   commit  — turn the hold into a sale (`stock −= qty`, `reserved −= qty`)
 *
 * Every write happens inside the caller's transaction, with the variant
 * row locked first — two concurrent reserves on the same variant cannot
 * pass each other through a gap because the lock serialises them.
 *
 * `order_item_id` ties a movement to its order line: the unique index on
 * (order_item_id, type) means a second `reserve`, `release` or `commit` on
 * the same line is a unique-violation error, not a double-spend.
 */
final class InventoryService
{
    /**
     * Hold stock for an order line.
     *
     * The variant must already be locked — the caller locks it before
     * touching `reserved`. Returns false when there is not enough free
     * stock, so the caller can roll the whole order back.
     */
    public function reserve(ProductVariant $variant, int $quantity, ?OrderItem $orderItem = null): bool
    {
        if ($variant->availableStock() < $quantity) {
            return false;
        }

        $stockBefore = (int) $variant->stock;
        $reservedBefore = (int) $variant->reserved;

        $variant->reserved = $reservedBefore + $quantity;
        $variant->save();

        InventoryTransaction::create([
            'variant_id' => $variant->id,
            'type' => InventoryTransaction::TYPE_RESERVE,
            'quantity' => $quantity,
            'order_item_id' => $orderItem?->id,
            'stock_before' => $stockBefore,
            'stock_after' => $stockBefore,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $reservedBefore + $quantity,
        ]);

        return true;
    }

    /**
     * Give back held stock — cancel, expiry, or an edited order.
     */
    public function release(ProductVariant $variant, int $quantity, ?OrderItem $orderItem = null): void
    {
        $stockBefore = (int) $variant->stock;
        $reservedBefore = (int) $variant->reserved;

        $newReserved = max(0, $reservedBefore - $quantity);
        $variant->reserved = $newReserved;
        $variant->save();

        InventoryTransaction::create([
            'variant_id' => $variant->id,
            'type' => InventoryTransaction::TYPE_RELEASE,
            'quantity' => $quantity,
            'order_item_id' => $orderItem?->id,
            'stock_before' => $stockBefore,
            'stock_after' => $stockBefore,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $newReserved,
        ]);
    }

    /**
     * Turn a hold into a sale — stock leaves the shelf, the reservation
     * becomes a purchase.
     */
    public function commit(ProductVariant $variant, int $quantity, ?OrderItem $orderItem = null): void
    {
        $stockBefore = (int) $variant->stock;
        $reservedBefore = (int) $variant->reserved;

        $variant->stock = max(0, $stockBefore - $quantity);
        $variant->reserved = max(0, $reservedBefore - $quantity);
        $variant->save();

        InventoryTransaction::create([
            'variant_id' => $variant->id,
            'type' => InventoryTransaction::TYPE_COMMIT,
            'quantity' => $quantity,
            'order_item_id' => $orderItem?->id,
            'stock_before' => $stockBefore,
            'stock_after' => $variant->stock,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $variant->reserved,
        ]);
    }

    /**
     * Put stock back on the shelf — an admin's correction.
     */
    public function restock(ProductVariant $variant, int $quantity): void
    {
        $stockBefore = (int) $variant->stock;
        $reservedBefore = (int) $variant->reserved;

        $variant->stock = $stockBefore + $quantity;
        $variant->save();

        if ($stockBefore <= 0 && $variant->stock > 0) {
            \App\Jobs\NotifyStockAlertsJob::dispatch($variant->product_id, $variant->id)->afterCommit();
        }

        InventoryTransaction::create([
            'variant_id' => $variant->id,
            'type' => InventoryTransaction::TYPE_RESTOCK,
            'quantity' => $quantity,
            'stock_before' => $stockBefore,
            'stock_after' => $variant->stock,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $variant->reserved,
        ]);
    }
}
