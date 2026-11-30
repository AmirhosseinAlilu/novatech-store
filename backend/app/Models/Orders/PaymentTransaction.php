<?php

namespace App\Models\Orders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment's log — what the gateway actually said and did.
 *
 * Each row is what the gateway told us, sanitised — never a card number, a
 * token, or a secret the gateway would not want logged.
 */
class PaymentTransaction extends Model
{
    /** A ledger row is written once and never updated — no updated_at column. */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'payment_id',
        'type',
        'status',
        'gateway_reference',
        'meta',
        'created_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
