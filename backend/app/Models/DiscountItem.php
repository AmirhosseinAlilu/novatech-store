<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One target of a discount campaign — a product or a category it applies to.
 *
 * A discount with no items is storewide; each row narrows it. The polymorphic
 * `applicable` is the dictionary the manager picked, and the composite unique
 * index keeps a product from being listed twice on the same campaign.
 */
class DiscountItem extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'discount_id',
        'applicable_type',
        'applicable_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_id' => 'integer',
            'applicable_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Discount, $this> */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /** @return MorphTo<Model, $this> */
    public function applicable(): MorphTo
    {
        return $this->morphTo();
    }
}
