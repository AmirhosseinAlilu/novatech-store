<?php

namespace App\Models;

use App\Models\Orders\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The stock ledger — how a variant's count changed.
 *
 * `reserve` holds stock for an order, `release` gives it back on cancel or
 * expiry, `commit` turns the hold into a real sale, `restock`/`adjustment`
 * are the admin's corrections. `order_item_id` ties the movement to its
 * order line so a double release or commit on the same line is impossible
 * — the unique index is the guard, not a hope.
 */
class InventoryTransaction extends Model
{
    public const TYPE_RESERVE = 'reserve';
    public const TYPE_RELEASE = 'release';
    public const TYPE_COMMIT = 'commit';
    public const TYPE_RESTOCK = 'restock';
    public const TYPE_ADJUSTMENT = 'adjustment';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'variant_id',
        'type',
        'quantity',
        'reference_id',
        'reference_type',
        'order_item_id',
        'return_item_id',
        'stock_before',
        'stock_after',
        'reserved_before',
        'reserved_after',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'variant_id' => 'integer',
            'quantity' => 'integer',
            'reference_id' => 'integer',
            'order_item_id' => 'integer',
            'return_item_id' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
            'reserved_before' => 'integer',
            'reserved_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
