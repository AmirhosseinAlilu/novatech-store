<?php

namespace App\Actions\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Fix the cart — the "clean up what broke" path.
 *
 * A cart can go stale: a price moved, a variant went out of stock, a product
 * was unpublished. The read path reports those as warnings; the sanitize
 * path fixes them. Clamped quantities are clamped to the current available
 * count, and lines whose variant is genuinely gone are removed — not hidden,
 * because a cart that quietly forgets it has a problem is worse than one
 * that shows it.
 *
 * The report tells the caller what changed so the UI can say "3 items were
 * adjusted" rather than "your cart is different now".
 */
final class SanitizeCart
{
    /**
     * @return array{lines: list<array>, removed: int, clamped: int}
     */
    public function execute(Cart $cart): array
    {
        $removed = 0;
        $clamped = 0;

        return DB::transaction(function () use ($cart, &$removed, &$clamped): array {
            $lines = $cart->items()->with('variant.product')->get();
            $kept = [];

            foreach ($lines as $item) {
                $variant = $item->variant;
                $available = $this->availableQuantity($variant);

                if ($available === 0) {
                    $item->delete();
                    $removed++;
                    continue;
                }

                if ($available !== null && $item->quantity > $available) {
                    $item->quantity = $available;
                    $item->save();
                    $clamped++;
                }

                $kept[] = $item;
            }

            $cart->touchActivity();

            return [
                'lines' => $kept,
                'removed' => $removed,
                'clamped' => $clamped,
            ];
        });
    }

    private function availableQuantity(ProductVariant $variant): ?int
    {
        $product = $variant->product;
        if (! $variant->is_active || $product->status->value !== 'active' || $product->deleted_at !== null) {
            return 0;
        }

        return min($variant->stock ?? 0, config('shop.cart.max_quantity_per_line'));
    }
}
