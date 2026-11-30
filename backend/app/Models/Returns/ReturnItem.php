<?php

namespace App\Models\Returns;

use App\Enums\InspectionResult;
use App\Enums\RestockDisposition;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Models\Orders\OrderItem;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    use HasFactory;

    protected $table = 'return_items';

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'order_item_id',
        'quantity',
        'reason_code',
        'condition',
        'quantity_received',
        'quantity_accepted',
        'inspection_result',
        'restock_disposition',
        'gross_amount',
        'deduction_amount',
        'deduction_reason_code',
        'net_amount',
        'note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'return_request_id' => 'integer',
            'order_item_id' => 'integer',
            'quantity' => 'integer',
            'reason_code' => ReturnReason::class,
            'condition' => ReturnCondition::class,
            'quantity_received' => 'integer',
            'quantity_accepted' => 'integer',
            'inspection_result' => InspectionResult::class,
            'restock_disposition' => RestockDisposition::class,
            'gross_amount' => 'integer',
            'deduction_amount' => 'integer',
            'net_amount' => 'integer',
        ];
    }

    /** @return BelongsTo<ReturnRequest, $this> */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function getCustomerCommentAttribute(): ?string
    {
        return $this->note;
    }
}
