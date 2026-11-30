<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $from_path
 * @property string $to_path
 * @property int $status_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SlugRedirect extends Model
{
    use HasFactory;

    protected $table = 'slug_redirects';

    protected $fillable = [
        'from_path',
        'to_path',
        'status_code',
    ];

    protected $casts = [
        'status_code' => 'integer',
    ];
}
