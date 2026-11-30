<?php

namespace App\Services\Search;

use App\Models\Brand;
use App\Support\TextNormalizer;
use Illuminate\Support\Collection;

final class BrandSearchDocumentBuilder
{
    /**
     * @param Collection<int, Brand> $brands
     * @return list<array<string, mixed>>
     */
    public function build(Collection $brands): array
    {
        $docs = [];

        foreach ($brands as $brand) {
            $productCount = (int) ($brand->products_count ?? 0);
            $bucket = $productCount > 0 ? (int) floor(log10($productCount) * 10) : 0;

            $docs[] = [
                'id' => (int) $brand->id,
                'name' => TextNormalizer::normalise($brand->name ?? ''),
                'product_count_bucket' => $bucket,
            ];
        }

        return $docs;
    }
}
