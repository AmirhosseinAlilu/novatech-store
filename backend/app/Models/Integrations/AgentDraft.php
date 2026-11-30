<?php

namespace App\Models\Integrations;

use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentDraft extends Model
{
    use HasFactory;

    protected static function newFactory(): \Database\Factories\AgentDraftFactory
    {
        return \Database\Factories\AgentDraftFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'client_id',
        'type',
        'target_type',
        'target_id',
        'content',
        'confidence',
        'reasoning',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'action_taken',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'target_id' => 'integer',
            'content' => 'array',
            'confidence' => 'float',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
            'action_taken' => 'array',
        ];
    }

    /** @return BelongsTo<ApiClient, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'client_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Resolve the live domain target model for side-by-side comparison.
     */
    public function resolveTarget(): ?Model
    {
        return match ($this->target_type) {
            'question' => Question::query()->with('product')->find($this->target_id),
            'review' => Review::query()->with('product')->find($this->target_id),
            'order' => Order::query()->find($this->target_id),
            'product' => Product::query()->find($this->target_id),
            default => null,
        };
    }

    /**
     * @param Builder<AgentDraft> $query
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    /**
     * @param Builder<AgentDraft> $query
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    /**
     * @param Builder<AgentDraft> $query
     */
    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', 'rejected');
    }
}
