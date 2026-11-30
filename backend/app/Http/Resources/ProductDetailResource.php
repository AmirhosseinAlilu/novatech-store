<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Services\Seo\SeoMetaResolver;
use App\Support\CategoryTreeService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The full product page payload.
 *
 * Everything a detail view needs, still an explicit allow-list — a Resource
 * is what decides what leaves the API, and `toArray()` on a model is how an
 * internal field leaks. The card fields are present so the page can reuse the
 * listing's components; the rest is the detail.
 *
 * `variants` is the pickable set — active rows only, each carrying the price
 * the checkout phase will charge and a capped availability hint. `options` is
 * the variant-selector's shape: the declared axes with the values each one
 * takes, so the UI can render "Colour: Red/Blue" without walking the variants
 * itself.
 *
 * @mixin Product
 */
final class ProductDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $card = (new ProductCardResource($this->resource))->toArray($request);

        return [
            ...$card,
            'min_price_cents' => $this->min_price_cents,
            'max_price_cents' => $this->max_price_cents,
            'sku' => $this->sku,
            'description' => $this->description,
            'breadcrumbs' => $this->breadcrumbs(),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'options' => $this->options(),
            'specifications' => AttributeValueResource::collection($this->whenLoaded('descriptiveValues')),
            'rating_summary' => [
                'average' => $this->rating_avg === null ? null : $this->rating_avg / 10,
                'count' => $this->rating_count ?? 0,
                'distribution' => $this->ratingDistribution(),
            ],
            'seo' => $this->seoPayload(),
            'weight' => null,
            'dimensions' => null,
            'published_at' => $this->published_at?->toISOString(),
        ];
    }

    /**
     * The trail back to the root, ready for a breadcrumb strip.
     *
     * @return list<array{slug: string, name: string}>
     */
    private function breadcrumbs(): array
    {
        $categories = $this->whenLoaded('categories');
        $category = $categories instanceof Collection ? $categories->first() : null;

        if ($category === null) {
            return [];
        }

        return collect(app(CategoryTreeService::class)->ancestorsOf($category))
            ->map(fn ($cat): array => ['slug' => $cat->slug, 'name' => $cat->name])
            ->values()
            ->all();
    }

    /**
     * The declared axes with their available values, grouped for the selector.
     *
     * A product's `attributes` are the axes it varies along (Size, Colour); the
     * concrete values live on its variants. This reshapes them into the
     * "axis → values" map the UI renders, deduplicated across variants.
     *
     * @return list<array{slug: string, name: string, values: list<array{slug: string, value: string, color_hex: string|null}>}>
     */
    private function options(): array
    {
        $axes = $this->whenLoaded('attributes');
        $variants = $this->whenLoaded('variants');

        if (! $axes instanceof Collection || ! $variants instanceof Collection
            || $axes->isEmpty() || $variants->isEmpty()) {
            return [];
        }

        $options = [];
        foreach ($axes as $attribute) {
            $seen = [];
            $values = [];

            foreach ($variants as $variant) {
                foreach ($variant->attributeValues as $value) {
                    if ($value->attribute_id !== $attribute->id || isset($seen[$value->id])) {
                        continue;
                    }

                    $seen[$value->id] = true;
                    $values[] = [
                        'slug' => $value->slug,
                        'value' => $value->value,
                        'color_hex' => $value->color_hex,
                    ];
                }
            }

            $options[] = [
                'slug' => $attribute->slug,
                'name' => $attribute->name,
                'values' => $values,
            ];
        }

        return $options;
    }

    /**
     * Build SEO payload combining backward-compatible keys and authoritative SeoData structure.
     *
     * @return array<string, mixed>
     */
    private function seoPayload(): array
    {
        $seoResult = app(SeoMetaResolver::class)->resolveProduct($this->resource);
        $seoData = $seoResult->seo?->toArray() ?? [];

        $attributes = $this->resource instanceof \Illuminate\Database\Eloquent\Model ? $this->resource->getAttributes() : [];
        $metaTitle = $attributes['meta_title'] ?? $this->name;
        $metaDescription = $attributes['meta_description'] ?? $this->short_description;

        return [
            // Backward compatibility
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
            'canonical_url' => $seoData['canonical'] ?? url("/products/{$this->slug}"),
            'og_image' => $this->whenLoaded('primaryImage')?->publicUrl(),

            // Authoritative SEO payload
            'title' => $seoData['title'] ?? $metaTitle,
            'description' => $seoData['description'] ?? $metaDescription,
            'canonical' => $seoData['canonical'] ?? url("/products/{$this->slug}"),
            'robots' => $seoData['robots'] ?? 'index,follow',
            'og' => $seoData['og'] ?? null,
            'twitter' => $seoData['twitter'] ?? null,
            'breadcrumbs' => $seoData['breadcrumbs'] ?? [],
            'json_ld' => $seoData['json_ld'] ?? [],
        ];
    }

    /**
     * Placeholder for the star histogram the review phase will fill.
     *
     * Kept as a real shape so the response contract does not change when
     * ratings land — the distribution is all-zero until Phase 11 writes it.
     *
     * @return array{1: int, 2: int, 3: int, 4: int, 5: int}
     */
    private function ratingDistribution(): array
    {
        return [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    }
}
