<?php

namespace App\Models\Orders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An order's status trail — the audit log.
 *
 * Every status change writes one row here in the same transaction, so the
 * order's "what happened and when" is always answerable without log files.
 * `actor_type` distinguishes user, system (expiry, payment callback) and
 * admin actions so a disputed transition has a name attached.
 */
class OrderStatusHistory extends Model
{
    /** An audit row is written once and never updated — no updated_at column. */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'note',
        'meta',
        'created_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'actor_id' => 'integer',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
