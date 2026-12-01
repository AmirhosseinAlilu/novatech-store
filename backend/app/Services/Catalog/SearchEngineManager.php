<?php

namespace App\Services\Catalog;

use App\Contracts\ProductSearchEngine;
use App\Models\Setting;
use App\Services\Search\SearchCircuitBreaker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SearchEngineManager implements ProductSearchEngine
{
    private ?string $activeEngine = null;

    private ?bool $settingEnabledMemo = null;

    public function __construct(
        private readonly MeilisearchProductSearchEngine $meili,
        private readonly DatabaseProductSearchEngine $database,
        private readonly SearchCircuitBreaker $circuitBreaker,
    ) {}

    /**
     * Determine whether Meilisearch is currently candidate engine.
     */
    public function isMeilisearchEnabled(): bool
    {
        if (config('search.engine') !== 'meilisearch') {
            return false;
        }

        if ($this->settingEnabledMemo === null) {
            $this->settingEnabledMemo = (bool) Cache::remember('setting:search.meilisearch_enabled', 60, function () {
                $row = Setting::query()->find('search.meilisearch_enabled');

                return $row ? (bool) $row->value : true;
            });
        }

        if (! $this->settingEnabledMemo) {
            return false;
        }

        return ! $this->circuitBreaker->isOpen();
    }

    /**
     * @return list<int>
     */
    public function search(string $term, int $limit = 1000): array
    {
        if ($this->isMeilisearchEnabled()) {
            try {
                $ids = $this->meili->search($term, $limit);
                $this->circuitBreaker->recordSuccess();
                $this->activeEngine = 'meilisearch';

                return $ids;
            } catch (Throwable $e) {
                $this->circuitBreaker->recordFailure($e);
                Log::warning('Search fallback engaged: Meilisearch unavailable, falling back to database engine', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->activeEngine = 'database';

        return $this->database->search($term, $limit);
    }

    /**
     * @return list<int>
     */
    public function suggestProducts(string $term, int $limit = 5): array
    {
        if ($this->isMeilisearchEnabled()) {
            try {
                $ids = $this->meili->suggestProducts($term, $limit);
                $this->circuitBreaker->recordSuccess();
                $this->activeEngine = 'meilisearch';

                return $ids;
            } catch (Throwable $e) {
                $this->circuitBreaker->recordFailure($e);
                Log::warning('Search fallback engaged for product suggestions: Meilisearch unavailable, falling back to database engine', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->activeEngine = 'database';

        return $this->database->suggestProducts($term, $limit);
    }

    /**
     * @return Collection<int, array{kind: 'brand'|'category', id: int, name: string, slug: string}>
     */
    public function suggestTaxonomy(string $term, int $limit = 6): Collection
    {
        if ($this->isMeilisearchEnabled()) {
            try {
                $tax = $this->meili->suggestTaxonomy($term, $limit);
                $this->circuitBreaker->recordSuccess();
                $this->activeEngine = 'meilisearch';

                return $tax;
            } catch (Throwable $e) {
                $this->circuitBreaker->recordFailure($e);
                Log::warning('Search fallback engaged for taxonomy suggestions: Meilisearch unavailable, falling back to database engine', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->activeEngine = 'database';

        return $this->database->suggestTaxonomy($term, $limit);
    }

    public function supportsRelevance(string $term): bool
    {
        if ($this->isMeilisearchEnabled()) {
            return $this->meili->supportsRelevance($term);
        }

        return $this->database->supportsRelevance($term);
    }

    /**
     * Return [sql, bindings] for database relevance scoring if the active engine is Database.
     *
     * @return array{0: string|null, 1: list<mixed>}|null
     */
    public function relevanceOrderBy(string $term): ?array
    {
        if ($this->getActiveEngineName() === 'database') {
            return $this->database->relevanceOrderBy($term);
        }

        return null;
    }

    /**
     * Returns 'meilisearch' or 'database'.
     */
    public function getActiveEngineName(): string
    {
        return $this->activeEngine ?? ($this->isMeilisearchEnabled() ? 'meilisearch' : 'database');
    }
}
