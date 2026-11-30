<?php

namespace App\Models\Messaging;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CommunicationPreference extends Model
{
    public $timestamps = false;

    protected $table = 'communication_preferences';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
