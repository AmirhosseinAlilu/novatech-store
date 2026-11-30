<?php

namespace App\Models\Integrations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    protected $fillable = [
        'endpoint_id',
        'event_id',
        'event_type',
        'payload',
        'status',
        'attempts',
        'next_attempt_at',
        'locked_until',
        'last_http_status',
        'last_duration_ms',
        'last_error',
        'delivered_at',
        'origin',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'last_http_status' => 'integer',
            'last_duration_ms' => 'integer',
            'next_attempt_at' => 'datetime',
            'locked_until' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id');
    }
}
