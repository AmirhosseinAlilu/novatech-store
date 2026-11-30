<?php

namespace App\Models\Search;

use Illuminate\Database\Eloquent\Model;

final class SearchIndexOutbox extends Model
{
    protected $table = 'search_index_outbox';

    protected $fillable = [
        'entity',
        'entity_id',
        'op',
        'attempts',
        'available_at',
        'locked_until',
        'last_error',
    ];

    protected $casts = [
        'available_at' => 'datetime',
        'locked_until' => 'datetime',
        'attempts' => 'integer',
        'entity_id' => 'integer',
    ];
}
