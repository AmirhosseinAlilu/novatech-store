<?php

namespace App\Http\Controllers\Api\V1\Admin\Search;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Search\SearchIndexOutbox;
use App\Models\Setting;
use App\Services\Catalog\SearchEngineManager;
use App\Services\Search\MeiliClient;
use App\Services\Search\SearchCircuitBreaker;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class SearchStatusController extends Controller
{
    public function status(
        MeiliClient $client,
        SearchCircuitBreaker $cb,
        SearchEngineManager $manager
    ): JsonResponse {
        $meiliStatus = 'unavailable';
        $version = null;
        $stats = null;
        $error = null;

        try {
            $health = $client->health();
            if (($health['status'] ?? '') === 'available') {
                $meiliStatus = 'available';
                $verRes = $client->version();
                $version = $verRes['pkgVersion'] ?? null;
                $stats = $client->stats();
            }
        } catch (Throwable $e) {
            $error = $client->redact($e->getMessage());
        }

        $dbPublishedProducts = Product::query()->published()->count();
        $dbCategories = Category::query()->active()->count();
        $dbBrands = Brand::query()->active()->count();

        $outboxPending = SearchIndexOutbox::query()->whereNull('locked_until')->count();
        $outboxParked = SearchIndexOutbox::query()->where('attempts', '>=', 5)->count();

        $settingRow = Setting::query()->find('search.meilisearch_enabled');
        $meiliEnabled = $settingRow ? (bool) $settingRow->value : true;

        return ApiResponse::success([
            'health' => $meiliStatus,
            'version' => $version,
            'error' => $error,
            'stats' => $stats,
            'counts' => [
                'db_published_products' => $dbPublishedProducts,
                'db_categories' => $dbCategories,
                'db_brands' => $dbBrands,
                'outbox_pending' => $outboxPending,
                'outbox_parked' => $outboxParked,
            ],
            'engine' => [
                'configured' => config('search.engine'),
                'active' => $manager->getActiveEngineName(),
                'meilisearch_enabled' => $meiliEnabled,
                'circuit_breaker_open' => $cb->isOpen(),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $request->validate([
            'meilisearch_enabled' => ['required', 'boolean'],
        ]);

        $enabled = $request->boolean('meilisearch_enabled');

        Setting::updateOrCreate(
            ['key' => 'search.meilisearch_enabled'],
            ['value' => $enabled]
        );

        Cache::forget('setting:search.meilisearch_enabled');

        return ApiResponse::success([
            'meilisearch_enabled' => $enabled,
            'message' => $enabled
                ? 'Meilisearch engine enabled successfully.'
                : 'Meilisearch engine disabled; switched to database search engine.',
        ]);
    }

    public function resetCircuitBreaker(SearchCircuitBreaker $cb): JsonResponse
    {
        $cb->reset();

        return ApiResponse::success([
            'circuit_breaker_open' => false,
            'message' => 'Search circuit breaker reset successfully.',
        ]);
    }
}
