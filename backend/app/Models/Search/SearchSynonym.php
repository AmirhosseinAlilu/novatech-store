<?php

namespace App\Models\Search;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SearchSynonym extends Model
{
    protected $table = 'search_synonyms';

    protected $fillable = [
        'terms',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'terms' => 'array',
        'is_active' => 'boolean',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
