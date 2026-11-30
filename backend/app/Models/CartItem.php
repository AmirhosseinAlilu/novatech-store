<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A cart line — one variant, one quantity.
 *
 * The pair (cart_id, variant_id) is unique so a customer cannot put the same
 * variant in twice; adding it again increments the quantity instead of
 * stacking a duplicate row.
 *
 * `price_at_add` is the price the variant had when the customer put it in —
 * informational only, never a total. The cart's real total is computed live
 * every time it is read, because a price can change between "added" and
 * "checked out", and the customer must see the current price, not a stale
 * one. The warning that a price moved comes from comparing this column to
 * the live price, not from storing a total.
 *
 * @property int $id
 * @property int $cart_id
 * @property int $variant_id
 * @property int $quantity
 * @property int|null $price_at_add
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CartItem extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'cart_id',
        'variant_id',
        'quantity',
        'price_at_add',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cart_id' => 'integer',
            'variant_id' => 'integer',
            'quantity' => 'integer',
            'price_at_add' => 'integer',
        ];
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
