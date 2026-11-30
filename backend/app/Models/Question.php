<?php

namespace App\Models;

use App\Enums\QuestionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's question on a product.
 *
 * `body_hash` is the sha1 of the NORMALIZED body — the dedupe key that
 * makes "the same question asked twice" a database constraint, not a
 * similarity guess. `answered_at` is denormalized so the public list's
 * `answered` filter never joins the answers table.
 */
class Question extends Model
{
    /** @use HasFactory<\Database\Factories\QuestionFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'user_id',
        'body',
        'body_hash',
        'status',
        'moderated_by',
        'moderated_at',
        'moderation_reason',
        'moderation_note',
        'answered_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'user_id' => 'integer',
            'status' => QuestionStatus::class,
            'moderated_by' => 'integer',
            'moderated_at' => 'datetime',
            'answered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /** @return HasMany<Answer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class)->orderBy('created_at');
    }

    /**
     * Whether the question is publicly visible.
     */
    public function isApproved(): bool
    {
        return $this->status === QuestionStatus::Approved;
    }

    /**
     * @param Builder<Question> $query
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', QuestionStatus::Approved);
    }
}
