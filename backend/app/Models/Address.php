<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A saved shipping address — the customer's own book.
 *
 * `is_default` marks the one the checkout preselects; only one row per user
 * may carry it, and the flag is moved in a transaction so two concurrent
 * "make default" calls cannot leave both set.
 *
 * Soft-deleted rows stay in the database for order history's sake — the
 * address a past order was shipped to must still exist to read.
 */
class Address extends Model
{
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'recipient_name',
        'recipient_phone',
        'province_id',
        'city_id',
        'address_line',
        'postal_code',
        'plaque',
        'unit',
        'is_default',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'province_id' => 'integer',
            'city_id' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
