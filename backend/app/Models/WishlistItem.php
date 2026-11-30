<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A wishlist line — one product, saved once.
 *
 * The pair (wishlist_id, product_id) is unique so a heart toggles rather
 * than stacks. A product that is later unpublished stays in the row so the
 * user still sees it in their list — but it is filtered out of the public
 * read so the storefront does not resurrect it.
 *
 * @property int $id
 * @property int $wishlist_id
 * @property int $product_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class WishlistItem extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'wishlist_id',
        'product_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'wishlist_id' => 'integer',
            'product_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Wishlist, $this> */
    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(Wishlist::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
