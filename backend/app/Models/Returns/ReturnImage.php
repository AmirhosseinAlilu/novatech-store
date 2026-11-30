<?php

namespace App\Models\Returns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnImage extends Model
{
    protected $table = 'return_images';

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'return_item_id',
        'path',
        'file_name',
        'mime_type',
        'file_size',
        'thumb_path',
        'width',
        'height',
        'sort_order',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'return_request_id' => 'integer',
            'return_item_id' => 'integer',
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function getUrlAttribute(): string
    {
        return \Illuminate\Support\Facades\Storage::disk('public')->url($this->path);
    }

    /** @return BelongsTo<ReturnRequest, $this> */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    /** @return BelongsTo<ReturnItem, $this> */
    public function returnItem(): BelongsTo
    {
        return $this->belongsTo(ReturnItem::class);
    }
}
