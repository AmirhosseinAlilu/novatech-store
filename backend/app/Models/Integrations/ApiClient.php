<?php

namespace App\Models\Integrations;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiClient extends Model
{
    use HasFactory;

    protected static function newFactory(): \Database\Factories\ApiClientFactory
    {
        return \Database\Factories\ApiClientFactory::new();
    }

    protected $fillable = [
        'name',
        'key_id',
        'secret_hash',
        'previous_secret_hash',
        'previous_secret_expires_at',
        'scopes',
        'ip_allowlist',
        'is_active',
        'expires_at',
        'last_used_at',
        'last_used_ip_hash',
        'failed_attempts',
        'locked_until',
        'created_by',
    ];

    protected $hidden = [
        'secret_hash',
        'previous_secret_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'ip_allowlist' => 'array',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'locked_until' => 'datetime',
            'previous_secret_expires_at' => 'datetime',
            'failed_attempts' => 'integer',
        ];
    }

    public function hasScope(string $scope): bool
    {
        $scopes = $this->scopes ?? [];
        return in_array($scope, $scopes, true);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValid(): bool
    {
        return $this->is_active && ! $this->isLocked() && ! $this->isExpired();
    }

    /**
     * @return HasMany<ApiClientAudit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(ApiClientAudit::class, 'client_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
