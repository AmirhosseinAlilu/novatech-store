<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One uploaded photo on a review.
 *
 * Paths are relative to the public disk — the API turns them into URLs;
 * the file on disk is what `ReviewImageProcessor` actually wrote, never
 * what the client asked for.
 */
class ReviewImage extends Model
{
    /** @use HasFactory<\Database\Factories\ReviewImageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'review_id',
        'path',
        'thumb_path',
        'width',
        'height',
        'sort_order',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'review_id' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Review, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    /**
     * The public URL for the full image.
     */
    public function publicUrl(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    /**
     * The public URL for the thumbnail.
     */
    public function thumbUrl(): string
    {
        return Storage::disk('public')->url($this->thumb_path);
    }
}
