<?php

namespace App\Services\Catalog;

use App\Contracts\ProductSearchEngine;
use App\Services\Search\MeiliClient;
use App\Services\Search\SearchIndexNames;
use App\Support\TextNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

final class MeilisearchProductSearchEngine implements ProductSearchEngine
{
    public function __construct(
        private readonly MeiliClient $client,
    ) {}

    /**
     * @return list<int>
     */
    public function search(string $term, int $limit = 1000): array
    {
        $normalised = TextNormalizer::normalise($term);
        if ($normalised === '') {
            return [];
        }

        $effectiveLimit = min($limit, (int) config('search.candidate_limit', 1000));
        $cacheTtl = (int) config('search.cache_ttl', 30);
        $cacheKey = 'search_candidates:' . md5("{$normalised}:{$effectiveLimit}");

        if ($cacheTtl > 0) {
            return Cache::remember($cacheKey, $cacheTtl, function () use ($normalised, $effectiveLimit): array {
                return $this->executeSearch($normalised, $effectiveLimit);
            });
        }

        return $this->executeSearch($normalised, $effectiveLimit);
    }

    /**
     * @return list<int>
     */
    private function executeSearch(string $query, int $limit): array
    {
        $index = SearchIndexNames::products();
        $res = $this->client->search($index, $query, [
            'limit' => $limit,
            'attributesToRetrieve' => ['id'],
        ]);

        $hits = $res['hits'] ?? [];
        $ids = [];
        foreach ($hits as $hit) {
            if (isset($hit['id'])) {
                $ids[] = (int) $hit['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<int>
     */
    public function suggestProducts(string $term, int $limit = 5): array
    {
        $normalised = TextNormalizer::normalise($term);
        if ($normalised === '') {
            return [];
        }

        return $this->executeSearch($normalised, $limit);
    }

    /**
     * @return Collection<int, array{kind: 'brand'|'category', id: int, name: string, slug: string}>
     */
    public function suggestTaxonomy(string $term, int $limit = 6): Collection
    {
        $normalised = TextNormalizer::normalise($term);
        if ($normalised === '') {
            return collect();
        }

        $half = max(1, intdiv($limit, 2));

        $res = $this->client->multiSearch([
            [
                'indexUid' => SearchIndexNames::categories(),
                'q' => $normalised,
                'limit' => $half,
                'attributesToRetrieve' => ['id', 'name', 'slug'],
            ],
            [
                'indexUid' => SearchIndexNames::brands(),
                'q' => $normalised,
                'limit' => $half,
                'attributesToRetrieve' => ['id', 'name', 'slug'],
            ],
        ]);

        $results = $res['results'] ?? [];
        $categoryHits = $results[0]['hits'] ?? [];
        $brandHits = $results[1]['hits'] ?? [];

        $brands = collect($brandHits)->map(fn (array $b): array => [
            'kind' => 'brand',
            'id' => (int) $b['id'],
            'name' => (string) $b['name'],
            'slug' => (string) $b['slug'],
        ]);

        $categories = collect($categoryHits)->map(fn (array $c): array => [
            'kind' => 'category',
            'id' => (int) $c['id'],
            'name' => (string) $c['name'],
            'slug' => (string) $c['slug'],
        ]);

        return $brands->concat($categories)->values();
    }

    public function supportsRelevance(string $term): bool
    {
        return TextNormalizer::normalise($term) !== '';
    }
}
