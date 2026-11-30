<?php

namespace App\Services\Search;

final class SearchSettingsBuilder
{
    public const ENGLISH_STOP_WORDS = [
        'a', 'an', 'the', 'and', 'or', 'for', 'of', 'in',
        'on', 'to', 'with', 'at', 'by', 'from', 'is', 'are',
    ];

    /**
     * @param string $indexType 'products', 'categories', or 'brands'
     * @param array<string, list<string>>|null $synonyms
     * @return array<string, mixed>
     */
    public static function build(string $indexType, ?array $synonyms = null): array
    {
        if (str_contains($indexType, 'categories')) {
            return [
                'searchableAttributes' => ['name', 'parent_names'],
                'displayedAttributes' => ['id'],
                'rankingRules' => [
                    'words',
                    'typo',
                    'proximity',
                    'attribute',
                    'exactness',
                    'product_count_bucket:desc',
                ],
                'pagination' => [
                    'maxTotalHits' => 100,
                ],
            ];
        }

        if (str_contains($indexType, 'brands')) {
            return [
                'searchableAttributes' => ['name'],
                'displayedAttributes' => ['id'],
                'rankingRules' => [
                    'words',
                    'typo',
                    'proximity',
                    'attribute',
                    'exactness',
                    'product_count_bucket:desc',
                ],
                'pagination' => [
                    'maxTotalHits' => 100,
                ],
            ];
        }

        // Default: products
        $candidateLimit = (int) config('search.candidate_limit', 1000);

        $settings = [
            'searchableAttributes' => [
                'name',
                'sku_list',
                'brand',
                'category_path',
                'attributes',
                'short_description',
            ],
            'rankingRules' => [
                'words',
                'typo',
                'proximity',
                'attribute',
                'sort',
                'exactness',
                'is_in_stock:desc',
                'sales_count:desc',
                'rating_avg_x100:desc',
            ],
            'typoTolerance' => [
                'enabled' => true,
                'minWordSizeForTypos' => [
                    'oneTypo' => 4,
                    'twoTypos' => 9,
                ],
                'disableOnAttributes' => [
                    'sku_list',
                ],
            ],
            'pagination' => [
                'maxTotalHits' => $candidateLimit,
            ],
            'stopWords' => self::ENGLISH_STOP_WORDS,
            'displayedAttributes' => [
                'id',
            ],
        ];

        if ($synonyms !== null && $synonyms !== []) {
            $settings['synonyms'] = $synonyms;
        }

        return $settings;
    }
}
