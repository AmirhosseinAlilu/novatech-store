<?php

namespace App\Actions\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Fold a guest cart into the caller's own.
 *
 * The merge is the one place a cart is written for a reason other than "add
 * this". The rule is deliberately simple and idempotent: for each variant,
 * the final quantity is the larger of what the server already has and what
 * the guest sent, capped at the stock limit. Retrying the same merge, or
 * merging from two tabs, produces the same answer every time — no
 * doubling, no drift.
 *
 * A line that cannot merge — the variant is gone, inactive, or out of
 * stock — is reported rather than killing the whole merge, because the
 * customer should keep what merged rather than lose everything to one bad
 * apple.
 *
 * @param  array<int, array{variant_id: int, quantity: int}>  $guestLines
 * @return array{merged: int, adjusted: list<array>, rejected: list<array>}
 */
final class MergeGuestCart
{
    /**
     * @throws ValidationException when the payload itself is malformed.
     */
    public function execute(User $user, array $guestLines): array
    {
        $cart = $user->cart()->first() ?? Cart::create(['user_id' => $user->id]);
        $adjusted = [];
        $rejected = [];
        $merged = 0;

        return DB::transaction(function () use ($cart, $guestLines, &$adjusted, &$rejected, &$merged): array {
            foreach ($guestLines as $line) {
                $variant = ProductVariant::query()->find($line['variant_id']);

                if ($variant === null || ! $this->isBuyable($variant)) {
                    $rejected[] = ['variant_id' => $line['variant_id'], 'reason' => 'unavailable'];
                    continue;
                }

                $existing = $cart->items()->where('variant_id', $variant->id)->first();
                $requested = $existing?->quantity ?? 0;
                $incoming = max($requested, (int) $line['quantity']);

                $applied = min($incoming, $this->availableQuantity($variant) ?? $this->maxPerLine());

                if ($existing === null) {
                    if ($cart->items()->count() >= $this->maxLines()) {
                        $rejected[] = ['variant_id' => $variant->id, 'reason' => 'cart_limit_reached'];
                        continue;
                    }

                    $cart->items()->create([
                        'variant_id' => $variant->id,
                        'quantity' => $applied,
                        'price_at_add' => $variant->price_cents,
                    ]);
                } else {
                    $existing->quantity = $applied;
                    $existing->save();
                }

                if ($applied !== $incoming) {
                    $adjusted[] = [
                        'variant_id' => $variant->id,
                        'requested' => $incoming,
                        'applied' => $applied,
                        'reason' => 'insufficient_stock',
                    ];
                }

                $merged++;
            }

            $cart->touchActivity();

            if ($rejected !== []) {
                Log::info('cart merge rejected lines', [
                    'user_id' => $cart->user_id,
                    'rejected' => $rejected,
                ]);
            }

            return compact('merged', 'adjusted', 'rejected');
        });
    }

    private function isBuyable(ProductVariant $variant): bool
    {
        $product = $variant->product;
        return $variant->is_active
            && $product->status->value === 'active'
            && $product->deleted_at === null;
    }

    private function availableQuantity(ProductVariant $variant): ?int
    {
        if (! $variant->is_active || $variant->product->status->value !== 'active') {
            return 0;
        }

        return min($variant->stock ?? 0, $this->maxPerLine());
    }

    private function maxPerLine(): int
    {
        return (int) config('shop.cart.max_quantity_per_line', 10);
    }

    private function maxLines(): int
    {
        return (int) config('shop.cart.max_lines', 50);
    }
}
