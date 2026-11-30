<?php

namespace App\Models\Returns;

use App\Enums\RefundStatus;
use App\Enums\RefundType;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'refunds';

    /** @var list<string> */
    protected $fillable = [
        'id',
        'order_id',
        'payment_id',
        'return_request_id',
        'type',
        'amount',
        'status',
        'method',
        'gateway_reference',
        'external_reference',
        'reason_code',
        'note',
        'attempts',
        'failure_reason',
        'requested_by',
        'completed_by',
        'idempotency_key',
        'succeeded_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'payment_id' => 'integer',
            'return_request_id' => 'integer',
            'type' => RefundType::class,
            'amount' => 'integer',
            'status' => RefundStatus::class,
            'attempts' => 'integer',
            'requested_by' => 'integer',
            'completed_by' => 'integer',
            'succeeded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<ReturnRequest, $this> */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }
}
