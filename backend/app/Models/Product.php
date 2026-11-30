<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The merchandising parent — what a customer browses and reads about.
 *
 * There is deliberately no sku, price or stock column. ADR-004 makes the
 * variant the sellable unit, so all three live on product_variants; a price
 * here would be a second source of truth that could drift
 * (docs/architecture/commerce.md).
 *
 * A product's price range in a listing is derived at read time from its
 * variants (`withMin`/`withMax`), never denormalised onto this row.
 *
 * `status` decides storefront visibility. Public queries constrain it to
 * Active; `draft` and `archived` products must never reach a customer.
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'brand_id',
        'name',
        'slug',
        'short_description',
        'description',
        'status',
        'is_returnable',
        'return_window_days',
        'is_featured',
        'min_price_cents',
        'max_price_cents',
        'compare_at_min_cents',
        'max_discount_percent',
        'rating_avg',
        'rating_count',
        'sales_count',
        'is_in_stock',
        'published_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'brand_id' => 'integer',
            'status' => ProductStatus::class,
            'is_returnable' => 'boolean',
            'return_window_days' => 'integer',
            'is_featured' => 'boolean',
            'min_price_cents' => 'integer',
            'max_price_cents' => 'integer',
            'compare_at_min_cents' => 'integer',
            'max_discount_percent' => 'integer',
            'rating_avg' => 'integer',
            'rating_count' => 'integer',
            'sales_count' => 'integer',
            'is_in_stock' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Only the variants a customer could actually buy.
     *
     * This exists as a relation, rather than as a `where` applied later, so the
     * price aggregate can be computed from it in SQL:
     *
     *     Product::withMin('activeVariants as min_price_cents', 'price_cents')
     *
     * which keeps a listing to one query instead of loading every variant of
     * every product on the page. An inactive variant must not set a product's
     * advertised price range.
     *
     * @return HasMany<ProductVariant, $this>
     */
    public function activeVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /**
     * The one image a listing shows for this product: its flagged primary
     * product-level shot, or failing that the first product-level one in
     * position order.
     *
     * Ordering inside a HasOne is safe because Eloquent keeps the first row it
     * sees per parent, and this ordering puts a primary first within each
     * product's own rows.
     *
     * @return HasOne<ProductImage, $this>
     */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)
            ->whereNull('variant_id')
            ->orderByDesc('is_primary')
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * The axes this product varies along. Only `variant` attributes may appear
     * here; the concrete values live on each variant.
     *
     * The table is named explicitly because Eloquent's alphabetical default
     * would be `attribute_product`, not the `product_attribute` we created.
     *
     * @return BelongsToMany<Attribute, $this>
     */
    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'product_attribute');
    }

    /**
     * Product-level specs that do not define a variant (Material, Origin).
     * Deliberately a different relation from `attributes`, and only
     * `descriptive` attributes' values may be attached.
     *
     * @return BelongsToMany<AttributeValue, $this>
     */
    public function descriptiveValues(): BelongsToMany
    {
        return $this->belongsToMany(AttributeValue::class, 'product_attribute_values');
    }

    /**
     * Storefront visibility. Applied explicitly at each public query rather
     * than as a global scope, so an admin query cannot inherit a hidden filter.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::Active);
    }

    public function isPublished(): bool
    {
        return $this->status === ProductStatus::Active && ! $this->trashed();
    }

    protected static function booted(): void
    {
        static::saved(function (Product $product): void {
            if ($product->isPublished()) {
                \App\Services\Search\SearchOutboxService::enqueueProduct($product->id, 'upsert');
            } else {
                \App\Services\Search\SearchOutboxService::enqueueProduct($product->id, 'delete');
            }
        });

        static::deleted(function (Product $product): void {
            \App\Services\Search\SearchOutboxService::enqueueProduct($product->id, 'delete');
        });

        static::restored(function (Product $product): void {
            if ($product->isPublished()) {
                \App\Services\Search\SearchOutboxService::enqueueProduct($product->id, 'upsert');
            }
        });
    }

    /** @param  Builder<Product>  $query */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * The variant a bare "add to cart" should use when the customer has not
     * chosen one. Every product has at least one variant, and exactly one of
     * them is the default; that invariant is kept by the catalog Actions, since
     * no plain unique index can express "at most one true per product".
     */
    public function defaultVariant(): ?ProductVariant
    {
        return $this->variants()->where('is_default', true)->first();
    }

    /**
     * The default variant's id, for the card's "add to cart" without loading
     * the whole variant.
     *
     * Read from the `default_variant_id` the listing query selected — a real
     * column on the product, not a computed attribute — so the card never
     * lazy-loads a variant just to answer it.
     */
    public function getDefaultVariantIdAttribute(): ?int
    {
        return $this->attributes['default_variant_id'] ?? null;
    }

    /**
     * Resolves product SKU from loaded variants or attributes without throwing in strict mode.
     */
    public function getSkuAttribute(): ?string
    {
        if ($this->relationLoaded('variants')) {
            return $this->variants->firstWhere('is_default', true)?->sku ?? $this->variants->first()?->sku;
        }

        return $this->attributes['sku'] ?? null;
    }

    /**
     * Resolves meta title safely under strict mode when column is omitted.
     */
    public function getMetaTitleAttribute(): ?string
    {
        return $this->attributes['meta_title'] ?? null;
    }

    /**
     * Resolves meta description safely under strict mode when column is omitted.
     */
    public function getMetaDescriptionAttribute(): ?string
    {
        return $this->attributes['meta_description'] ?? null;
    }

    /**
     * The lowest price across this product's active variants, in USD cents.
     *
     * Phase 5 denormalised the value onto this row — `min_price_cents` is a real
     * column now, kept in step with the variants by ProductAggregateService.
     * The accessor returns it when it is populated and falls back to the loaded
     * variants relation when a caller has one; it never lazy-loads to answer.
     */
    public function minPriceCents(): ?int
    {
        return $this->priceBound('min');
    }

    /** @see minPriceCents() */
    public function maxPriceCents(): ?int
    {
        return $this->priceBound('max');
    }

    /**
     * @param  'min'|'max'  $bound
     */
    private function priceBound(string $bound): ?int
    {
        $aggregate = $this->getAttribute("{$bound}_price_cents");

        if ($aggregate !== null) {
            return (int) $aggregate;
        }

        if (! $this->relationLoaded('variants')) {
            return null;
        }

        $prices = $this->variants->where('is_active', true)->pluck('price_cents');

        return $prices->isEmpty() ? null : (int) $prices->{$bound}();
    }
}
