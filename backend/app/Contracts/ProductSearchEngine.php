<?php

namespace App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a search backend must be able to answer.
 *
 * The interface is deliberately narrow — the listing asks for matching product
 * ids in ranked order, and suggestions asks for the first few hits across the
 * taxonomy. Everything a smarter engine would add (typo tolerance, synonyms,
 * Persian stemming, per-field boosts) lives behind this contract so
 * DatabaseProductSearchEngine can be swapped for Meilisearch or Elasticsearch
 * in one place without a controller ever learning the difference.
 *
 * search() returns product ids ordered by relevance, not a Builder — a real
 * engine returns ids and the caller hydrates them, and keeping that shape for
 * the database implementation means the swap changes no call sites.
 */
interface ProductSearchEngine
{
    /**
     * Ranked product ids matching the raw term.
     *
     * $term is the query as the customer typed it; the engine normalises it.
     * The ids come back best-first, deduplicated, and limited — the caller
     * applies its own pagination over the id set.
     *
     * @param  int  $limit  maximum ids to return; the engine may return fewer
     * @return list<int>
     */
    public function search(string $term, int $limit = 1000): array;

    /**
     * Ranked product ids matching a prefix, for autocomplete.
     *
     * A prefix is a weaker signal than a full term — "sam" should find
     * "samsung" but not rank it above an exact brand match — so the suggestion
     * path uses this rather than search() with a wildcard.
     *
     * @return list<int>
     */
    public function suggestProducts(string $term, int $limit = 5): array;

    /**
     * Brand and category hits for suggestions, ranked together.
     *
     * Returned as a single collection of small arrays so the caller can render
     * a "did you mean the brand X / category Y" block without knowing which
     * table produced which row.
     *
     * @return Collection<int, array{kind: 'brand'|'category', id: int, name: string, slug: string}>
     */
    public function suggestTaxonomy(string $term, int $limit = 6): Collection;

    /**
     * Whether the engine can produce a relevance ordering for the given term.
     *
     * DatabaseProductSearchEngine always can — it computes a score inline — but
     * a prefix-only suggestion against an empty term cannot, and a real engine
     * may decline for a term it has not indexed. Returning false tells the
     * listing to fall back to its default sort rather than order by a score
     * that does not exist.
     */
    public function supportsRelevance(string $term): bool;
}
