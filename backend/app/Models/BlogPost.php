<?php

namespace App\Models;

use App\Support\Content\BlockValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $author_id
 * @property int|null $category_id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property array $blocks
 * @property string|null $featured_image_path
 * @property string|null $featured_image_alt
 * @property string $status
 * @property Carbon|null $published_at
 * @property int $reading_minutes
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $og_image_path
 * @property bool $comments_enabled
 * @property int $comments_count
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class BlogPost extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'blog_posts';

    protected $fillable = [
        'author_id',
        'category_id',
        'title',
        'slug',
        'excerpt',
        'blocks',
        'featured_image_path',
        'featured_image_alt',
        'status',
        'published_at',
        'reading_minutes',
        'meta_title',
        'meta_description',
        'og_image_path',
        'comments_enabled',
        'comments_count',
    ];

    protected $casts = [
        'blocks' => 'array',
        'published_at' => 'datetime',
        'reading_minutes' => 'integer',
        'comments_enabled' => 'boolean',
        'comments_count' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<BlogCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    /**
     * @return BelongsToMany<BlogTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTag::class, 'blog_post_tags', 'blog_post_id', 'blog_tag_id');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'blog_post_id');
    }

    /**
     * Scope only visible published posts: published status and published_at in the past.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Whether this post is publicly visible.
     */
    public function isPublished(): bool
    {
        return $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->isPast();
    }

    /**
     * Absolute URL to featured image.
     */
    public function featuredImageUrl(): ?string
    {
        if (! $this->featured_image_path) {
            return null;
        }

        return Storage::disk('public')->url($this->featured_image_path);
    }

    /**
     * Absolute URL to Open Graph image.
     */
    public function ogImageUrl(): ?string
    {
        $path = $this->og_image_path ?: $this->featured_image_path;
        if (! $path) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Recalculate and update reading minutes from blocks.
     */
    public function refreshReadingMinutes(): void
    {
        $this->reading_minutes = BlockValidator::calculateReadingMinutes($this->blocks ?? []);
    }
}
