<?php

namespace App\Services\Search;

use App\Models\Product;
use App\Support\TextNormalizer;
use Illuminate\Support\Collection;

final class ProductSearchDocumentBuilder
{
    /**
     * Build search documents from a collection of products with preloaded relations.
     *
     * @param Collection<int, Product> $products
     * @return list<array<string, mixed>>
     */
    public function build(Collection $products): array
    {
        $documents = [];

        foreach ($products as $product) {
            $documents[] = $this->buildOne($product);
        }

        return $documents;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOne(Product $product): array
    {
        // 1. Gather SKUs
        $skus = [];
        if ($product->sku !== null && $product->sku !== '') {
            $skus[] = $product->sku;
        }

        if ($product->relationLoaded('variants')) {
            foreach ($product->variants as $variant) {
                if ($variant->is_active && ! empty($variant->sku)) {
                    $skus[] = $variant->sku;
                }
            }
        }
        $skuList = implode(' ', array_unique($skus));

        // 2. Brand
        $brandText = '';
        if ($product->relationLoaded('brand') && $product->brand !== null) {
            $brandText = $product->brand->name;
            if (! empty($product->brand->slug)) {
                $brandText .= ' ' . $product->brand->slug;
            }
        }

        // 3. Category Path
        $categoriesText = [];
        if ($product->relationLoaded('categories')) {
            foreach ($product->categories as $category) {
                $categoriesText[] = $category->name;
                // Add ancestors if category has path/ancestors
                if ($category->relationLoaded('ancestors')) {
                    foreach ($category->ancestors as $ancestor) {
                        $categoriesText[] = $ancestor->name;
                    }
                }
            }
        }
        $categoryPath = implode(' ', array_unique($categoriesText));

        // 4. Attributes
        $attrValues = [];
        if ($product->relationLoaded('descriptiveValues')) {
            foreach ($product->descriptiveValues as $val) {
                if (! empty($val->value)) {
                    $attrValues[] = $val->value;
                }
            }
        }
        $attributesText = implode(' ', array_unique($attrValues));

        // 5. Short Description (plain text, <= 300 chars)
        $shortDesc = strip_tags($product->short_description ?? '');
        $shortDesc = mb_substr($shortDesc, 0, 300);

        // 6. Numeric ranking hints
        $isInStock = ! empty($product->is_in_stock) ? 1 : 0;
        $salesCount = (int) ($product->sales_count ?? 0);
        $ratingAvgX100 = (int) round(((float) ($product->rating_avg ?? 0)) * 10);

        return [
            'id' => (int) $product->id,
            'name' => TextNormalizer::normalise($product->name ?? ''),
            'sku_list' => TextNormalizer::normalise($skuList),
            'brand' => TextNormalizer::normalise($brandText),
            'category_path' => TextNormalizer::normalise($categoryPath),
            'attributes' => TextNormalizer::normalise($attributesText),
            'short_description' => TextNormalizer::normalise($shortDesc),
            'is_in_stock' => $isInStock,
            'sales_count' => $salesCount,
            'rating_avg_x100' => $ratingAvgX100,
        ];
    }
}
