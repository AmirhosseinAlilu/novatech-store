<?php

use App\Models\Permission;
use App\Models\Search\SearchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('search_runs')->delete();
    DB::table('search_terms')->delete();
    DB::table('search_term_daily')->delete();

    Permission::firstOrCreate(['name' => 'search.view']);
    Permission::firstOrCreate(['name' => 'search.manage']);
    Permission::firstOrCreate(['name' => 'search.reindex']);

    $this->staff = User::factory()->create();
    $this->staff->givePermissionTo(['search.view', 'search.manage', 'search.reindex']);
});

it('fetches search engine status with health, counts, and engine states', function () {
    Http::fake([
        'http://127.0.0.1:7700/health' => Http::response(['status' => 'available'], 200),
        'http://127.0.0.1:7700/version' => Http::response(['pkgVersion' => '1.12.0'], 200),
        'http://127.0.0.1:7700/stats' => Http::response(['databaseSize' => 1024], 200),
    ]);

    $res = $this->actingAs($this->staff)->getJson('/api/v1/admin/search/status');
    $res->assertOk()
        ->assertJsonPath('data.health', 'available')
        ->assertJsonPath('data.version', '1.12.0')
        ->assertJsonStructure([
            'data' => [
                'health',
                'version',
                'counts' => ['db_published_products', 'outbox_pending'],
                'engine' => ['configured', 'active', 'meilisearch_enabled', 'circuit_breaker_open'],
            ],
        ]);
});

it('updates search settings to toggle meilisearch kill switch', function () {
    $res = $this->actingAs($this->staff)->putJson('/api/v1/admin/search/settings', [
        'meilisearch_enabled' => false,
    ]);

    $res->assertOk()
        ->assertJsonPath('data.meilisearch_enabled', false);

    expect(DB::table('settings')->where('key', 'search.meilisearch_enabled')->value('value'))->toBe('false');
});

it('resets circuit breaker via admin endpoint', function () {
    $res = $this->actingAs($this->staff)->postJson('/api/v1/admin/search/circuit-breaker/reset');
    $res->assertOk()
        ->assertJsonPath('data.circuit_breaker_open', false);
});

it('lists search runs with pagination', function () {
    SearchRun::create([
        'type' => 'reindex',
        'status' => 'succeeded',
        'docs_total' => 100,
        'docs_indexed' => 100,
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    $res = $this->actingAs($this->staff)->getJson('/api/v1/admin/search/runs');
    $res->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'reindex');
});

it('returns search analytics summary, top searches, and daily trends', function () {
    DB::table('search_terms')->insert([
        'normalized_term' => 'smartphone',
        'term' => 'smartphone',
        'searches_count' => 45,
        'zero_results_count' => 0,
        'last_searched_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('search_term_daily')->insert([
        'date' => now()->toDateString(),
        'normalized_term' => 'smartphone',
        'searches_count' => 45,
        'zero_results_count' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $res = $this->actingAs($this->staff)->getJson('/api/v1/admin/search/analytics');
    $res->assertOk()
        ->assertJsonPath('data.summary.total_searches_30d', 45)
        ->assertJsonPath('data.top_searches.0.term', 'smartphone');
});
