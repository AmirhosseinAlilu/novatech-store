<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One normalized search term and its storewide count.
 *
 * The popularity list `/search/popular` serves. `term` is the display spelling
 * of whoever searched it first; `normalized_term` is the dedup key produced by
 * TextNormalizer, so case, diacritic, and digit variants share one row.
 *
 * Written only by LogSearchTerm's atomic upsert — never user-visible input to
 * an admin form, so there is nothing to guard beyond the unique index itself.
 */
class SearchTerm extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'normalized_term',
        'term',
        'searches_count',
        'last_searched_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'searches_count' => 'integer',
            'last_searched_at' => 'datetime',
        ];
    }
}
