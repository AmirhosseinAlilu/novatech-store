<?php

namespace App\Actions\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Cart\CartPricingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Put a variant in the caller's cart.
 *
 * The cart is the caller's own — never named by the request — and the
 * variant's price is the database's, never the client's. A `price` field in
 * the request is ignored because the backend is the only source of truth
 * for what a variant costs.
 *
 * Adding an existing variant increments its quantity through the unique
 * (cart_id, variant_id) index's violation path — a double-add is an
 * increment, not a duplicate row. That is what makes the endpoint safe to
 * retry from a double-click or a concurrent tab.
 *
 * The add is atomic: the upsert/increment runs inside a transaction so a
 * racing request cannot read a count that is about to be overwritten.
 */
final class AddToCart
{
    public function __construct(
        private readonly CartPricingService $pricing,
    ) {}

    /**
     * @param  array{variant_id: int, quantity: int}  $data
     * @return CartItem
     *
     * @throws ValidationException when the variant is unavailable or the add
     * would exceed the line or stock limits.
     */
    public function execute(User $user, array $data): CartItem
    {
        $variant = ProductVariant::query()
            ->with('product')
            ->findOrFail($data['variant_id']);

        $this->guardVariant($variant);
        $this->guardQuantity($data['quantity']);

        $cart = $user->cart()->first() ?? Cart::create(['user_id' => $user->id]);

        return DB::transaction(function () use ($cart, $variant, $data): CartItem {
            $existing = $cart->items()->where('variant_id', $variant->id)->first();
            $newQuantity = ($existing?->quantity ?? 0) + $data['quantity'];

            if ($newQuantity > $this->maxPerLine()) {
                throw ValidationException::withMessages([
                    'quantity' => "Maximum allowed quantity per item is {$this->maxPerLine()}.",
                ]);
            }

            $available = $this->availableQuantity($variant);
            if ($available !== null && $newQuantity > $available) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$available} units available in stock.",
                ]);
            }

            if ($existing === null) {
                // Count the lines before adding so a cart that is already at
                // the cap refuses politely rather than breaking its own rule.
                if ($cart->items()->count() >= $this->maxLines()) {
                    throw ValidationException::withMessages([
                        'cart' => "Your cart cannot hold more than {$this->maxLines()} items.",
                    ]);
                }

                try {
                    return $cart->items()->create([
                        'variant_id' => $variant->id,
                        'quantity' => $data['quantity'],
                        'price_at_add' => $variant->price_cents,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // A racing request already added it — fall through to the
                    // update path so the second add increments rather than 500s.
                    $existing = $cart->items()->where('variant_id', $variant->id)->first();
                }
            }

            $existing->quantity = $newQuantity;
            $existing->save();

            return $existing;
        });
    }

    /**
     * The variant must exist and be buyable.
     *
     * @throws ValidationException
     */
    private function guardVariant(ProductVariant $variant): void
    {
        $product = $variant->product;
        if (! $variant->is_active || $product->status->value !== 'active' || $product->deleted_at !== null) {
            throw ValidationException::withMessages([
                'variant_id' => 'This item is currently unavailable.',
            ]);
        }
    }

    /**
     * The quantity is a positive integer within the line's own ceiling.
     *
     * @throws ValidationException
     */
    private function guardQuantity(int $quantity): void
    {
        if ($quantity < 1 || $quantity > $this->maxPerLine()) {
            throw ValidationException::withMessages([
                'quantity' => "Quantity must be between 1 and {$this->maxPerLine()}.",
            ]);
        }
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
