<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'province_id',
        'name',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'province_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }
}
