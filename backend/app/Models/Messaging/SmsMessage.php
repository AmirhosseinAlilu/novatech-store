<?php

namespace App\Models\Messaging;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SmsMessage extends Model
{
    protected $table = 'sms_messages';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'params_meta' => 'array',
            'segments' => 'integer',
            'cost' => 'integer',
            'sent_at' => 'datetime',
            'available_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
