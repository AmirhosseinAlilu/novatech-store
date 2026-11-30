<?php

namespace App\Http\Controllers\Api\V1\Compare;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * GET /api/v1/compare?ids=1,2,3
 *
 * The comparison matrix — a stateless read of 2–4 products in the same
 * primary category. The payload is the card fields plus the attribute rows
 * the frontend's table renders, so the caller can lay out a real table
 * rather than guessing at columns.
 *
 * All ids must share the same primary category — a laptop and a shoe cannot
 * meaningfully sit in the same table — and unknown or unpublished ids are
 * omitted rather than failing the request, because the client's own compare
 * list is what named them.
 */
final class ListCompareController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $ids = collect(explode(',', (string) request('ids', '')))
            ->map(fn (string $id): ?int => is_numeric($id) ? (int) $id : null)
            ->filter()
            ->unique()
            ->values();

        $min = config('shop.compare.min_products', 2);
        $max = config('shop.compare.max_products', 4);

        if ($ids->count() < $min || $ids->count() > $max) {
            return ApiResponse::error('invalid_count', "The number of products must be between {$min} and {$max}.", 422);
        }

        $products = Product::query()
            ->published()
            ->with('brand', 'categories', 'primaryImage', 'descriptiveValues.attribute')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $found = $products->keys();
        $missing = $ids->filter(fn (int $id): bool => ! $found->contains($id))->values()->all();

        if ($products->isEmpty()) {
            return ApiResponse::error('no_products', 'No products found.', 404);
        }

        // The comparison only makes sense inside one category — a laptop and
        // a shoe share no axes to compare on.
        $categories = $products->map(fn (Product $p): ?int => $p->categories->first()?->id)->filter()->unique();
        if ($categories->count() > 1) {
            return ApiResponse::error('incompatible_categories', 'Products must belong to the same category.', 422);
        }

        return ApiResponse::success([
            'products' => $products->values()->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'image' => $p->primaryImage ? ['url' => $p->primaryImage->publicUrl(), 'alt' => $p->primaryImage->alt_text] : null,
                'brand' => $p->brand?->name,
                'min_price_cents' => $p->min_price_cents,
                'rating_avg' => $p->rating_avg,
                'rating_count' => $p->rating_count,
            ]),
            'rows' => $this->buildRows($products),
        ], ['missing_ids' => $missing]);
    }

    /**
     * Build the comparison rows — one row per axis the products share.
     *
     * The rows are grouped like the detail page's specifications: a section
     * per attribute, a row per attribute value the products actually have.
     * `is_different` is what the "only differences" toggle keys on.
     *
     * @param  Collection<int, Product>  $products
     * @return list<array>
     */
    private function buildRows(Collection $products): array
    {
        $rows = [];

        // Price row — always present.
        $prices = $products->map(fn (Product $p): ?int => $p->min_price_cents);
        $rows[] = [
            'key' => 'price',
            'label' => 'Price',
            'group' => 'Price',
            'values' => $products->mapWithKeys(fn (Product $p): array => [(string) $p->id => $p->min_price_cents])->all(),
            'is_different' => $prices->unique()->count() > 1,
        ];

        // Rating row.
        $ratings = $products->map(fn (Product $p): ?float => $p->rating_avg === null ? null : $p->rating_avg / 10);
        $rows[] = [
            'key' => 'rating',
            'label' => 'Rating',
            'group' => 'Rating',
            'values' => $products->mapWithKeys(fn (Product $p): array => [
                (string) $p->id => $p->rating_avg === null ? null : round($p->rating_avg / 10, 1),
            ])->all(),
            'is_different' => $ratings->unique()->count() > 1,
        ];

        // Brand row.
        $brands = $products->map(fn (Product $p): ?string => $p->brand?->name);
        $rows[] = [
            'key' => 'brand',
            'label' => 'Brand',
            'group' => 'Brand',
            'values' => $products->mapWithKeys(fn (Product $p): array => [(string) $p->id => $p->brand?->name])->all(),
            'is_different' => $brands->unique()->count() > 1,
        ];

        // Attribute rows — one per descriptive attribute the products share.
        $attributes = collect();
        foreach ($products as $product) {
            foreach ($product->descriptiveValues as $value) {
                $attributes->put($value->attribute_id, $value->attribute);
            }
        }

        foreach ($attributes->sortBy('sort_order')->values() as $attribute) {
            $values = $products->mapWithKeys(function (Product $p) use ($attribute): array {
                $value = $p->descriptiveValues->firstWhere('attribute_id', $attribute->id);
                return [(string) $p->id => $value?->value];
            });

            $rows[] = [
                'key' => "attr_{$attribute->id}",
                'label' => $attribute->name,
                'group' => 'Specifications',
                'values' => $values->all(),
                'is_different' => $values->unique()->count() > 1,
            ];
        }

        return $rows;
    }
}
