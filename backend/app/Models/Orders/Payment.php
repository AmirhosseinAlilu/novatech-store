<?php

namespace App\Models\Orders;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment attempt on an order.
 *
 * `reference` is the random token in the callback URL — a guessable URL
 * would let a stranger fake a payment callback, so the reference is 32
 * characters of entropy rather than a sequence.
 *
 * `gateway_reference` is the provider's own handle (the authority it
 * returns at initiate time) so the callback can find the payment again
 * without exposing our own ids.
 */
class Payment extends Model
{
    /** @use HasFactory<\Database\Factories\PaymentFactory> */
    use HasFactory;

    /**
     * See Order::newFactory — same non-namespaced factory.
     */
    protected static function newFactory(): \Database\Factories\PaymentFactory
    {
        return \Database\Factories\PaymentFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'gateway',
        'amount',
        'refunded_total',
        'status',
        'reference',
        'gateway_reference',
        'requires_refund',
        'initiated_at',
        'paid_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'amount' => 'integer',
            'refunded_total' => 'integer',
            'status' => PaymentStatus::class,
            'requires_refund' => 'boolean',
            'initiated_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Returns\Refund, $this> */
    public function refunds(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Returns\Refund::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<PaymentTransaction, $this> */
    public function transactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }
}
