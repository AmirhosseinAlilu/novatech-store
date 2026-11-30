<?php

namespace App\Models\Integrations;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    protected $fillable = [
        'name',
        'url',
        'secret',
        'previous_secret',
        'previous_secret_expires_at',
        'events',
        'include_contact',
        'is_active',
        'consecutive_failures',
        'disabled_at',
        'disabled_reason',
        'created_by',
    ];

    protected $hidden = [
        'secret',
        'previous_secret',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'previous_secret' => 'encrypted',
            'previous_secret_expires_at' => 'datetime',
            'events' => 'array',
            'include_contact' => 'boolean',
            'is_active' => 'boolean',
            'consecutive_failures' => 'integer',
            'disabled_at' => 'datetime',
        ];
    }

    public function isSubscribedTo(string $eventType): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $events = $this->events ?? [];
        return in_array($eventType, $events, true) || in_array('*', $events, true);
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
