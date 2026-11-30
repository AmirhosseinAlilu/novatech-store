<?php

namespace App\Models\Returns;

use App\Enums\ReturnStatus;
use App\Models\Orders\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReturnRequest extends Model
{
    use HasFactory;

    protected $table = 'return_requests';

    /** @var list<string> */
    protected $fillable = [
        'number',
        'order_id',
        'user_id',
        'status',
        'customer_note',
        'admin_note',
        'refund_shipping',
        'shipping_override_reason',
        'return_carrier',
        'return_tracking_code',
        'customer_shipped_at',
        'requested_at',
        'approved_at',
        'received_at',
        'inspected_at',
        'completed_at',
        'closed_at',
        'rejection_reason_code',
        'cancel_reason',
        'idempotency_key',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'user_id' => 'integer',
            'status' => ReturnStatus::class,
            'refund_shipping' => 'boolean',
            'customer_shipped_at' => 'datetime',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'received_at' => 'datetime',
            'inspected_at' => 'datetime',
            'completed_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReturnRequest $returnRequest): void {
            if (empty($returnRequest->number)) {
                $returnRequest->number = self::generateNumber();
            }
        });
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    /** @return HasMany<ReturnImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ReturnImage::class)->orderBy('sort_order');
    }

    /** @return HasMany<ReturnStatusHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(ReturnStatusHistory::class)->orderBy('created_at');
    }

    /** @return HasOne<Refund, $this> */
    public function refund(): HasOne
    {
        return $this->hasOne(Refund::class);
    }

    /**
     * Generate unique random return number: RT-XXXXXXXX
     */
    public static function generateNumber(): string
    {
        $characters = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $maxAttempts = 10;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $characters[random_int(0, strlen($characters) - 1)];
            }
            $number = 'RT-' . $code;

            if (! self::where('number', $number)->exists()) {
                return $number;
            }
        }

        return 'RT-' . strtoupper(\Illuminate\Support\Str::random(8));
    }
}
