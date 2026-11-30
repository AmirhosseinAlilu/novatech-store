<?php

namespace App\Models\Orders;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shipment on an order — the parcel the warehouse hands to a carrier.
 *
 * Phase 10 only reads this table; writes arrive in Phase 12 when the admin
 * fulfilment tooling exists. `carrier`/`tracking_code` are nullable because a
 * shipment can be created before the courier assigns a number.
 */
class Shipment extends Model
{
    /** @use HasFactory<\Database\Factories\ShipmentFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'carrier',
        'tracking_code',
        'shipped_at',
        'delivered_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * See Order::newFactory — same non-namespaced factory.
     */
    protected static function newFactory(): \Database\Factories\ShipmentFactory
    {
        return \Database\Factories\ShipmentFactory::new();
    }
}
