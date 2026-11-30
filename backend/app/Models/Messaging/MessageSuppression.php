<?php

namespace App\Models\Messaging;

use Illuminate\Database\Eloquent\Model;

final class MessageSuppression extends Model
{
    public $timestamps = false;

    protected $table = 'message_suppressions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
