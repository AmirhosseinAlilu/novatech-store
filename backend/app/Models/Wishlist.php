<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The wishlist — a saved-for-later shelf, one per user.
 *
 * Products rather than variants: a customer saves the product, not the
 * colour they happened to click, and the variant is picked when the item
 * moves to the cart. `user_id` is unique for the same reason as the cart.
 */
class Wishlist extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WishlistItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }
}
