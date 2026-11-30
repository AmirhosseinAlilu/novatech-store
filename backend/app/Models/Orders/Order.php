<?php

namespace App\Models\Orders;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An order — what the customer committed to buy.
 *
 * `number` is the public identifier — random, non-sequential, never the
 * internal `id` — so an order's URL is not guessable. `status` is the
 * state machine's answer to "where is this order", and `expires_at` is the
 * countdown on `pending`/`awaiting_payment` so an unpaid order does not
 * hold stock forever.
 *
 * `subtotal` is Σ original prices, `product_discount_total` is the
 * catalogue's own savings, `coupon_discount_total` is the code's, and
 * `grand_total` is what the customer pays:
 *   subtotal − product_discount − coupon_discount + shipping + tax
 *
 * All monetary amounts are stored as integer USD cents (`currency` defaults to `'USD'`).
 *
 * Snapshots are written, not referenced: the address, shipping method, and
 * customer details the order was placed under are the order's own copy —
 * an address edited later must not rewrite history.
 */
class Order extends Model
{
    /** @use HasFactory<\Database\Factories\OrderFactory> */
    use HasFactory;

    /**
     * The factory lives outside the model's namespace — HasFactory's
     * convention would look under Database\Factories\Orders\, so it is
     * named explicitly.
     */
    protected static function newFactory(): \Database\Factories\OrderFactory
    {
        return \Database\Factories\OrderFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'number',
        'user_id',
        'status',
        'currency',
        'subtotal',
        'product_discount_total',
        'coupon_discount_total',
        'shipping_total',
        'tax_total',
        'grand_total',
        'refunded_total',
        'coupon_code',
        'shipping_method_code',
        'shipping_method_name',
        'shipping_cost',
        'address_recipient_name',
        'address_recipient_phone',
        'address_province',
        'address_city',
        'address_line',
        'address_postal_code',
        'address_plaque',
        'address_unit',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_note',
        'expires_at',
        'placed_at',
        'paid_at',
        'delivered_at',
        'cancelled_at',
        'cancellation_reason',
        'idempotency_key',
        'request_hash',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'status' => OrderStatus::class,
            'subtotal' => 'integer',
            'product_discount_total' => 'integer',
            'coupon_discount_total' => 'integer',
            'shipping_total' => 'integer',
            'tax_total' => 'integer',
            'grand_total' => 'integer',
            'refunded_total' => 'integer',
            'shipping_cost' => 'integer',
            'expires_at' => 'datetime',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /**
     * The parcel, when it exists. One order has at most one shipment in
     * Phase 10 — admin tooling in Phase 12 decides whether partial
     * shipments ever multiply it.
     */
    public function shipment(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    /** @return HasMany<OrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->oldest();
    }

    /** @return HasMany<\App\Models\Returns\ReturnRequest, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(\App\Models\Returns\ReturnRequest::class);
    }

    /** @return HasMany<\App\Models\Returns\Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(\App\Models\Returns\Refund::class);
    }

    /**
     * Compute derived refund state: none | partial | full
     */
    public function refundState(): string
    {
        $refunded = (int) ($this->refunded_total ?? 0);
        $total = (int) ($this->grand_total ?? 0);

        if ($refunded <= 0) {
            return 'none';
        }

        if ($refunded >= $total) {
            return 'full';
        }

        return 'partial';
    }

    /**
     * Whether the order can still be paid.
     */
    public function isPayable(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Whether the order has been paid.
     */
    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * Whether the order may still be cancelled by the customer.
     */
    public function isCancellable(): bool
    {
        return in_array($this->status, [OrderStatus::Pending, OrderStatus::AwaitingPayment], true);
    }

    /**
     * A random, non-sequential order number — never the row id.
     */
    public static function generateNumber(): string
    {
        return Str::upper(Str::random(10));
    }
}