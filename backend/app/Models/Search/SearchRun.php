<?php

namespace App\Models\Search;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SearchRun extends Model
{
    protected $table = 'search_runs';

    protected $fillable = [
        'type',
        'status',
        'docs_total',
        'docs_indexed',
        'error',
        'started_at',
        'finished_at',
        'started_by',
        'meta',
    ];

    protected $casts = [
        'docs_total' => 'integer',
        'docs_indexed' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'meta' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
