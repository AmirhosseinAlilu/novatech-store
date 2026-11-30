<?php

namespace App\Models\Returns;

use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'return_status_histories';

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'note',
        'created_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'return_request_id' => 'integer',
            'from_status' => ReturnStatus::class,
            'to_status' => ReturnStatus::class,
            'actor_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ReturnRequest, $this> */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }
}
