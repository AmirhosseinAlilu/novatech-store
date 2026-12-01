<?php

namespace App\Actions\Catalog;

use App\Contracts\ProductSearchEngine;
use App\Models\Product;
use App\Models\SearchTerm;
use App\Support\CacheVersion;
use App\Support\TextNormalizer;
use Illuminate\Support\Collection;

/**
 * Autocomplete: the short list a search box shows as the customer types.
 *
 * One call asks the engine for its top product hits and top taxonomy hits,
 * then tacks on the storewide popular terms that start the same way — "sams"
 * suggests "samsung", "samsung galaxy", "samsung a55" before it suggests a
 * product. The popular block comes from the search_terms table the logging
 * job keeps, not a second scan of the catalogue.
 *
 * All three sections honour their configured caps — the search box is a
 * dropdown, not a search results page.
 */
final class GetSearchSuggestions
{
    public function __construct(
        private readonly ProductSearchEngine $engine,
    ) {}

    /**
     * @return array{products: Collection, taxonomy: Collection, popular: Collection}
     */
    public function execute(string $term): array
    {
        $normalised = TextNormalizer::normalise($term);
        if ($normalised === '') {
            return [
                'products' => collect(),
                'taxonomy' => collect(),
                'popular' => collect(),
            ];
        }

        $hash = md5($normalised);

        $catalogHits = CacheVersion::remember('catalog', "suggestions:cat:{$hash}", function () use ($term): array {
            return [
                'products' => $this->products($term),
                'taxonomy' => $this->engine->suggestTaxonomy($term),
            ];
        }, 300);

        $popular = CacheVersion::remember('search', "suggestions:pop:{$hash}", function () use ($term): Collection {
            return $this->popularTerms($term);
        }, 60);

        return [
            'products' => $catalogHits['products'],
            'taxonomy' => $catalogHits['taxonomy'],
            'popular' => $popular,
        ];
    }

    /**
     * The top product hits, hydrated just enough for a thumbnail row.
     */
    private function products(string $term): Collection
    {
        $ids = $this->engine->suggestProducts($term, (int) config('catalog.search.suggestion_products', 5));

        if ($ids === []) {
            return collect();
        }

        return Product::query()
            ->whereIn('id', $ids)
            ->with('primaryImage')
            ->get(['id', 'name', 'slug'])
            ->sortBy(fn (Product $p): int => array_search($p->id, $ids, true))
            ->values()
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'image_url' => $p->primaryImage?->publicUrl(),
            ]);
    }

    /**
     * Storewide terms that begin with what the customer typed.
     *
     * Prefix-only — "sams" suggests "samsung" but not "galaxy s24". The match
     * is against the normalized term so the same folding the search itself
     * uses applies here.
     */
    private function popularTerms(string $term): Collection
    {
        $normalised = TextNormalizer::normalise($term);
        $like = TextNormalizer::escapeLike($normalised).'%';

        return SearchTerm::query()
            ->where('normalized_term', 'like', $like)
            ->orderByDesc('searches_count')
            ->orderBy('term')
            ->limit((int) config('catalog.search.suggestion_terms', 5))
            ->get(['term'])
            ->pluck('term');
    }
}
