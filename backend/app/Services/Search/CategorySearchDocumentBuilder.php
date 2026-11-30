<?php

namespace App\Services\Search;

use App\Models\Category;
use App\Support\TextNormalizer;
use Illuminate\Support\Collection;

final class CategorySearchDocumentBuilder
{
    /**
     * @param Collection<int, Category> $categories
     * @return list<array<string, mixed>>
     */
    public function build(Collection $categories): array
    {
        $docs = [];

        foreach ($categories as $cat) {
            $parentNames = '';
            if ($cat->relationLoaded('ancestors')) {
                $parentNames = $cat->ancestors->pluck('name')->implode(' ');
            }

            $productCount = (int) ($cat->products_count ?? 0);
            $bucket = $productCount > 0 ? (int) floor(log10($productCount) * 10) : 0;

            $docs[] = [
                'id' => (int) $cat->id,
                'name' => TextNormalizer::normalise($cat->name ?? ''),
                'parent_names' => TextNormalizer::normalise($parentNames),
                'product_count_bucket' => $bucket,
            ];
        }

        return $docs;
    }
}
