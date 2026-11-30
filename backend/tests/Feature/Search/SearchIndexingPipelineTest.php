<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Search\SearchIndexOutbox;
use App\Models\Search\SearchRun;
use App\Services\Search\SearchIndexNames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('search.engine', 'meilisearch');
    Config::set('search.meili.host', 'http://127.0.0.1:7700');
    Config::set('search.meili.search_key', 'search-key-placeholder-32-chars-long!');
    Config::set('search.meili.admin_key', 'admin-key-placeholder-32-chars-long!');
});

it('enqueues outbox entry after product created/updated with zero network calls', function () {
    Http::fake();

    $product = Product::factory()->active()->create(['name' => 'Xiaomi Smartphone']);

    // Assert zero HTTP calls were made in request lifecycle
    Http::assertNothingSent();

    $outbox = DB::table('search_index_outbox')
        ->where('entity', 'product')
        ->where('entity_id', $product->id)
        ->first();

    expect($outbox)->not->toBeNull()
        ->and($outbox->op)->toBe('upsert');
});

it('coalesces multiple updates to the same product into one outbox row', function () {
    Http::fake();

    $product = Product::factory()->active()->create();
    $product->update(['name' => 'Updated Product Title 1']);
    $product->update(['name' => 'Updated Product Title 2']);

    $count = DB::table('search_index_outbox')
        ->where('entity', 'product')
        ->where('entity_id', $product->id)
        ->where('op', 'upsert')
        ->count();

    expect($count)->toBe(1);
});

it('syncs outbox documents to Meilisearch in batches and deletes finished rows', function () {
    $product = Product::factory()->active()->create(['name' => 'Samsung Galaxy Note']);

    Http::fake([
        'http://127.0.0.1:7700/indexes/*/documents*' => Http::response([
            'taskUid' => 101,
            'status' => 'enqueued',
        ], 202),
        'http://127.0.0.1:7700/tasks/101' => Http::response([
            'uid' => 101,
            'status' => 'succeeded',
        ], 200),
    ]);

    $this->artisan('search:sync')->assertSuccessful();

    // Outbox row should be deleted after successful sync
    $remaining = DB::table('search_index_outbox')
        ->where('entity', 'product')
        ->where('entity_id', $product->id)
        ->count();

    expect($remaining)->toBe(0);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/documents');
    });
});

it('executes zero-downtime reindex with tmp index, count verification, and swap', function () {
    Product::factory()->active()->count(3)->create();

    Http::fake([
        'http://127.0.0.1:7700/indexes' => Http::response(['taskUid' => 1], 202),
        'http://127.0.0.1:7700/indexes/*/settings' => Http::response(['taskUid' => 2], 202),
        'http://127.0.0.1:7700/indexes/*/documents*' => Http::response(['taskUid' => 3], 202),
        'http://127.0.0.1:7700/tasks/*' => Http::response(['status' => 'succeeded'], 200),
        'http://127.0.0.1:7700/indexes/*/stats' => Http::response(['numberOfDocuments' => 3], 200),
        'http://127.0.0.1:7700/swap-indexes' => Http::response(['taskUid' => 4], 202),
        'http://127.0.0.1:7700/indexes/swap-indexes' => Http::response(['taskUid' => 4], 202),
        'http://127.0.0.1:7700/indexes/*' => Http::response(['taskUid' => 5], 202), // delete tmp
    ]);

    $this->artisan('search:reindex', ['--swap' => true, '--only' => 'products'])
        ->assertSuccessful();

    // Verify swapIndexes was invoked
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'swap-indexes');
    });

    $run = DB::table('search_runs')->where('type', 'reindex')->first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe('succeeded')
        ->and($run->docs_total)->toBe(3);
});

it('aborts reindex when count mismatch occurs without touching live index', function () {
    Product::factory()->active()->count(3)->create();

    Http::fake([
        'http://127.0.0.1:7700/indexes' => Http::response(['taskUid' => 1], 202),
        'http://127.0.0.1:7700/indexes/*/settings' => Http::response(['taskUid' => 2], 202),
        'http://127.0.0.1:7700/indexes/*/documents*' => Http::response(['taskUid' => 3], 202),
        'http://127.0.0.1:7700/tasks/*' => Http::response(['status' => 'succeeded'], 200),
        // Return 2 documents instead of expected 3
        'http://127.0.0.1:7700/indexes/*/stats' => Http::response(['numberOfDocuments' => 2], 200),
        'http://127.0.0.1:7700/indexes/*' => Http::response(['taskUid' => 5], 202), // delete tmp
    ]);

    $this->artisan('search:reindex', ['--swap' => true, '--only' => 'products'])
        ->assertFailed();

    // swapIndexes must NEVER be called
    Http::assertNotSent(function ($request) {
        return str_contains($request->url(), 'swap-indexes');
    });

    $run = DB::table('search_runs')->where('type', 'reindex')->first();
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe('failed');
});

it('verifies index drift and enqueues outbox repair when requested', function () {
    $p1 = Product::factory()->active()->create();
    $p2 = Product::factory()->active()->create();

    // Meilisearch only returns p1 (p2 is missing)
    Http::fake([
        'http://127.0.0.1:7700/indexes/*/documents*' => Http::response([
            'results' => [
                ['id' => $p1->id],
            ],
            'total' => 1,
            'limit' => 1000,
            'offset' => 0,
        ], 200),
    ]);

    // Run verification with repair
    $this->artisan('search:verify', ['--repair' => true])
        ->assertSuccessful();

    // p2 should be enqueued in outbox for upsert
    $outbox = DB::table('search_index_outbox')
        ->where('entity', 'product')
        ->where('entity_id', $p2->id)
        ->first();

    expect($outbox)->not->toBeNull()
        ->and($outbox->op)->toBe('upsert');
});

it('reports search status with health, counts and outbox lag', function () {
    Http::fake([
        'http://127.0.0.1:7700/health' => Http::response(['status' => 'available'], 200),
        'http://127.0.0.1:7700/version' => Http::response(['pkgVersion' => '1.12.0'], 200),
        'http://127.0.0.1:7700/indexes/*/stats' => Http::response(['numberOfDocuments' => 50], 200),
        'http://127.0.0.1:7700/tasks*' => Http::response(['results' => []], 200),
    ]);

    $this->artisan('search:status', ['--json' => true])
        ->expectsOutputToContain('"health": "available"')
        ->assertSuccessful();
});

it('prunes old search runs and parked outbox rows', function () {
    DB::table('search_runs')->insert([
        'type' => 'reindex',
        'status' => 'succeeded',
        'created_at' => now()->subDays(200),
        'updated_at' => now()->subDays(200),
    ]);

    DB::table('search_index_outbox')->insert([
        'entity' => 'product',
        'entity_id' => 9999,
        'op' => 'upsert',
        'attempts' => 8,
        'last_error' => 'Parked permanently',
        'created_at' => now()->subDays(20),
        'updated_at' => now()->subDays(20),
    ]);

    $this->artisan('search:prune')->assertSuccessful();

    expect(DB::table('search_runs')->count())->toBe(0)
        ->and(DB::table('search_index_outbox')->where('entity_id', 9999)->count())->toBe(0);
});
