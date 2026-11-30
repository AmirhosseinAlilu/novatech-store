<?php

namespace App\Models\Search;

use Illuminate\Database\Eloquent\Model;

final class SearchTermDaily extends Model
{
    protected $table = 'search_term_daily';

    protected $fillable = [
        'date',
        'normalized_term',
        'searches_count',
        'zero_results_count',
    ];

    protected $casts = [
        'date' => 'date',
        'searches_count' => 'integer',
        'zero_results_count' => 'integer',
    ];
}
