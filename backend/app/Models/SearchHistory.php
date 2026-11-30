<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One user's remembered search.
 *
 * What GET /search/history lists and DELETE /search/history removes. One row
 * per (user, normalized term): asking for the same term again refreshes
 * last_searched_at and bumps search_count, so the list stays a timeline rather
 * than a log of raw hits.
 *
 * Rows belong to their user and only their user — user_id cascades and the
 * controller checks ownership through the SearchHistoryPolicy before delete.
 */
class SearchHistory extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'normalized_term',
        'term',
        'search_count',
        'last_searched_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'search_count' => 'integer',
            'last_searched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
