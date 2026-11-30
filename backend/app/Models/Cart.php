<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The cart — one per user, created lazily.
 *
 * The cart is a container, not an order: it exists only when the user has
 * put something in it, so it is created on the first add rather than on
 * sign-up. `user_id` is unique and cascades: a user who is deleted takes
 * their cart with them, and the uniqueness is what makes "one active cart"
 * a constraint rather than a hope.
 *
 * `last_activity_at` is the prune job's clock — a cart whose owner has not
 * touched it in `prune_after_days` is deleted, because a guest who never
 * logs in should not cost a row forever.
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon|null $last_activity_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Cart extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'last_activity_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CartItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * Touch the cart's activity clock.
     */
    public function touchActivity(): void
    {
        $this->last_activity_at = now();
        $this->save();
    }
}
