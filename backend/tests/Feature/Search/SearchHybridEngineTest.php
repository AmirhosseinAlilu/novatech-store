<?php

use App\Contracts\ProductSearchEngine;
use App\Enums\ProductSort;
use App\Jobs\LogSearchTerm;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SearchTerm;
use App\Models\User;
use App\Services\Catalog\DatabaseProductSearchEngine;
use App\Services\Catalog\MeilisearchProductSearchEngine;
use App\Services\Catalog\SearchEngineManager;
use App\Services\Search\MeiliClient;
use App\Services\Search\SearchCircuitBreaker;
use App\Support\Search\SearchQueryPrivacyFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    DB::table('search_terms')->delete();
    DB::table('search_histories')->delete();
    DB::table('search_term_daily')->delete();
    Config::set('search.engine', 'meilisearch');
    Config::set('search.meili.host', 'http://127.0.0.1:7700');
    Config::set('search.meili.search_key', 'search-key');
    Config::set('search.meili.admin_key', 'admin-key');
    Config::set('search.circuit_breaker.threshold', 5);
    Config::set('search.circuit_breaker.cooldown_seconds', 30);
});

describe('SearchQueryPrivacyFilter', function () {
    it('detects sensitive patterns and blocks logging', function () {
        // Safe terms
        expect(SearchQueryPrivacyFilter::shouldLog('Samsung smartphone'))->toBeTrue()
            ->and(SearchQueryPrivacyFilter::shouldLog('ASUS ZenBook 14 laptop'))->toBeTrue()
            ->and(SearchQueryPrivacyFilter::shouldLog('Nike running shoes'))->toBeTrue();

        // Phone numbers (>= 8 consecutive digits)
        expect(SearchQueryPrivacyFilter::shouldLog('09121234567'))->toBeFalse()
            ->and(SearchQueryPrivacyFilter::shouldLog('۰۹۱۲۱۲۳۴۵۶۷'))->toBeFalse()
            ->and(SearchQueryPrivacyFilter::shouldLog('Call 09123456789 support'))->toBeFalse();

        // 10-digit ID numbers
        expect(SearchQueryPrivacyFilter::shouldLog('0012345678'))->toBeFalse();

        // Email addresses
        expect(SearchQueryPrivacyFilter::shouldLog('test@example.com'))->toBeFalse()
            ->and(SearchQueryPrivacyFilter::shouldLog('Support info@shop.example'))->toBeFalse();

        // Bank card patterns (16 digits or 4x4)
        expect(SearchQueryPrivacyFilter::shouldLog('6037991812345678'))->toBeFalse()
            ->and(SearchQueryPrivacyFilter::shouldLog('6037-9918-1234-5678'))->toBeFalse();

        // IBAN
        expect(SearchQueryPrivacyFilter::shouldLog('IR120120000000001234567890'))->toBeFalse();

        // Too long query (> 60 chars)
        $longQuery = str_repeat('this is a very long search query phrase ', 3);
        expect(SearchQueryPrivacyFilter::shouldLog($longQuery))->toBeFalse();

        // Too many words (> 8 words)
        $manyWords = 'one two three four five six seven eight nine';
        expect(SearchQueryPrivacyFilter::shouldLog($manyWords))->toBeFalse();
    });

    it('skips writing search terms and history for privacy-violating queries', function () {
        $user = User::factory()->create();

        // Sensitive search
        LogSearchTerm::dispatchSync('09121234567', $user->id, 0);

        expect(DB::table('search_terms')->count())->toBe(0)
            ->and(DB::table('search_histories')->count())->toBe(0)
            ->and(DB::table('search_term_daily')->count())->toBe(0);

        // Safe search
        LogSearchTerm::dispatchSync('Samsung smartphone', $user->id, 5);

        expect(DB::table('search_terms')->count())->toBe(1)
            ->and(DB::table('search_histories')->count())->toBe(1)
            ->and(DB::table('search_term_daily')->count())->toBe(1);

        $daily = DB::table('search_term_daily')->first();
        expect($daily->searches_count)->toBe(1)
            ->and($daily->zero_results_count)->toBe(0);

        // Safe search with 0 results increments zero_results_count
        LogSearchTerm::dispatchSync('Samsung smartphone', $user->id, 0);

        $daily = DB::table('search_term_daily')->first();
        expect($daily->searches_count)->toBe(2)
            ->and($daily->zero_results_count)->toBe(1);
    });
});

describe('SearchCircuitBreaker and Hybrid Engine', function () {
    it('queries Meilisearch and returns candidate IDs', function () {
        $p1 = Product::factory()->active()->create(['name' => 'Samsung Galaxy S24']);
        $p2 = Product::factory()->active()->create(['name' => 'Samsung Galaxy A55']);

        Http::fake([
            'http://127.0.0.1:7700/indexes/*/search' => Http::response([
                'hits' => [
                    ['id' => $p2->id],
                    ['id' => $p1->id],
                ],
            ], 200),
        ]);

        $manager = app(SearchEngineManager::class);
        $ids = $manager->search('Samsung');

        expect($ids)->toBe([$p2->id, $p1->id])
            ->and($manager->getActiveEngineName())->toBe('meilisearch');
    });

    it('falls back to database engine when Meilisearch is unavailable', function () {
        $p1 = Product::factory()->active()->create(['name' => 'Samsung Galaxy S24']);

        // Meilisearch returns 500 error
        Http::fake([
            'http://127.0.0.1:7700/*' => Http::response(['message' => 'Internal server error'], 500),
        ]);

        $manager = app(SearchEngineManager::class);
        $ids = $manager->search('Samsung');

        // Should successfully fall back to database engine and find p1
        expect($ids)->toContain($p1->id)
            ->and($manager->getActiveEngineName())->toBe('database');
    });

    it('opens circuit breaker after 5 consecutive failures', function () {
        Http::fake([
            'http://127.0.0.1:7700/*' => Http::response(['message' => 'Service Unavailable'], 503),
        ]);

        $circuitBreaker = app(SearchCircuitBreaker::class);
        $manager = app(SearchEngineManager::class);

        expect($circuitBreaker->isOpen())->toBeFalse();

        // 5 failures
        for ($i = 0; $i < 5; $i++) {
            $manager->search('test');
        }

        expect($circuitBreaker->isOpen())->toBeTrue();

        // 6th call should immediately use database engine without calling Meilisearch HTTP
        Http::assertSentCount(5);
        $manager->search('test');
        Http::assertSentCount(5); // No new HTTP calls made!
    });
});

describe('ListProducts with Hybrid Search and Permissions', function () {
    it('applies relevance ordering using candidate IDs from Meilisearch', function () {
        $p1 = Product::factory()->active()->create(['name' => 'First Phone']);
        $p2 = Product::factory()->active()->create(['name' => 'Second Phone']);

        Http::fake([
            'http://127.0.0.1:7700/indexes/*/search' => Http::response([
                'hits' => [
                    ['id' => $p2->id],
                    ['id' => $p1->id],
                ],
            ], 200),
        ]);

        $response = $this->getJson('/api/v1/products?q=Phone&sort=relevance');
        $response->assertOk();

        $ids = $response->json('data.*.id');
        expect($ids)->toBe([$p2->id, $p1->id]);
    });

    it('shows search_engine in meta only to users with search.view permission', function () {
        Http::fake([
            'http://127.0.0.1:7700/indexes/*/search' => Http::response([
                'hits' => [],
            ], 200),
        ]);

        // Guest response
        $guestRes = $this->getJson('/api/v1/products?q=test');
        $guestRes->assertOk();
        expect($guestRes->json('meta.search_engine'))->toBeNull();

        // Staff without search.view
        $staffUser = User::factory()->create();
        $staffRes = $this->actingAs($staffUser)->getJson('/api/v1/products?q=test');
        $staffRes->assertOk();
        expect($staffRes->json('meta.search_engine'))->toBeNull();

        // Admin with search.view permission
        \App\Models\Permission::firstOrCreate(['name' => 'search.view']);
        $adminUser = User::factory()->create();
        $adminUser->givePermissionTo(['search.view']);
        $adminRes = $this->actingAs($adminUser)->getJson('/api/v1/products?q=test');
        $adminRes->assertOk();
        expect($adminRes->json('meta.search_engine'))->toBe('meilisearch');
    });
});
