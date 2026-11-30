<?php

namespace App\Providers;

use App\Contracts\ProductSearchEngine;
use App\Services\Catalog\DatabaseProductSearchEngine;
use App\Services\Catalog\SearchEngineManager;
use Illuminate\Support\ServiceProvider;

/**
 * Wire the search engine contract to its implementation.
 *
 * SearchEngineManager provides a hybrid engine with circuit breaker,
 * Meilisearch primary search, and automatic graceful fallback to DatabaseProductSearchEngine.
 */
final class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SearchEngineManager::class);
        $this->app->bind(ProductSearchEngine::class, SearchEngineManager::class);
    }
}
