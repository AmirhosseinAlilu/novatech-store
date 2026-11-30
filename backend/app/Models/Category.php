<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A node in the category tree.
 *
 * The tree is an adjacency list — a category knows only its parent — which is
 * the shape docs/architecture/database.md calls for. Cycles are prevented where
 * a parent is chosen, in the Form Requests, by walking the proposed parent's
 * ancestor chain; MySQL cannot express an acyclic self-referencing foreign key,
 * so the database cannot enforce it.
 *
 * Deleting is soft. A hard delete of a parent promotes its children to roots
 * instead of cascading, so no accidental subtree destruction is possible.
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'slug',
        'parent_id',
        'description',
        'image_path',
        'is_active',
        'sort_order',
    ];

    /**
     * Public storage URL for the category image.
     */
    public function imageUrl(): ?string
    {
        $imagePath = $this->attributes['image_path'] ?? null;
        if (!$imagePath) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->url($imagePath);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'category_product');
    }

    /**
     * Storefront visibility.
     *
     * Applied explicitly at each public query rather than as a global scope, so
     * that an admin query cannot inherit a hidden filter it did not ask for and
     * cannot forget to remove. See docs/decisions/ADR-011-catalog-attribute-model.md.
     *
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }
}
