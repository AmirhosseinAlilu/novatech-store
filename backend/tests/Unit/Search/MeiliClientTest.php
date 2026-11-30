<?php

uses(Tests\TestCase::class);

use App\Exceptions\Search\MeiliIndexNotFoundException;
use App\Exceptions\Search\MeiliRejectedException;
use App\Exceptions\Search\MeiliUnavailableException;
use App\Services\Search\MeiliClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Config::set('search.meili.host', 'http://127.0.0.1:7700');
    Config::set('search.meili.search_key', 'search-key-placeholder-32-chars-long!');
    Config::set('search.meili.admin_key', 'admin-key-placeholder-32-chars-long!');
});

it('sends search request with search key and returns result', function () {
    Http::fake([
        'http://127.0.0.1:7700/indexes/products/search' => Http::response([
            'hits' => [['id' => 10], ['id' => 20]],
            'estimatedTotalHits' => 2,
        ], 200),
    ]);

    $client = new MeiliClient();
    $result = $client->search('products', 'samsung', ['limit' => 10]);

    expect($result['hits'])->toHaveCount(2)
        ->and($result['hits'][0]['id'])->toBe(10);

    Http::assertSent(function ($request) {
        return $request->hasHeader('Authorization', 'Bearer search-key-placeholder-32-chars-long!')
            && $request->url() === 'http://127.0.0.1:7700/indexes/products/search'
            && $request['q'] === 'samsung'
            && $request['limit'] === 10;
    });
});

it('sends write requests with admin key', function () {
    Http::fake([
        'http://127.0.0.1:7700/indexes/products/documents*' => Http::response([
            'taskUid' => 42,
            'status' => 'enqueued',
        ], 202),
    ]);

    $client = new MeiliClient();
    $result = $client->addDocuments('products', [['id' => 1, 'name' => 'Test']]);

    expect($result['taskUid'])->toBe(42);

    Http::assertSent(function ($request) {
        return $request->hasHeader('Authorization', 'Bearer admin-key-placeholder-32-chars-long!');
    });
});

it('maps 404 index_not_found to MeiliIndexNotFoundException', function () {
    Http::fake([
        'http://127.0.0.1:7700/indexes/missing/search' => Http::response([
            'message' => 'Index `missing` not found.',
            'code' => 'index_not_found',
            'type' => 'invalid_request',
        ], 404),
    ]);

    $client = new MeiliClient();
    $client->search('missing', 'test');
})->throws(MeiliIndexNotFoundException::class);

it('maps 400/422 invalid request to MeiliRejectedException', function () {
    Http::fake([
        'http://127.0.0.1:7700/indexes/products/search' => Http::response([
            'message' => 'Invalid filter parameter.',
            'code' => 'invalid_filter',
            'type' => 'invalid_request',
        ], 400),
    ]);

    $client = new MeiliClient();
    $client->search('products', 'test');
})->throws(MeiliRejectedException::class);

it('maps connection error or 5xx to MeiliUnavailableException', function () {
    Http::fake([
        'http://127.0.0.1:7700/indexes/products/search' => Http::response('Server Error', 503),
    ]);

    $client = new MeiliClient();
    $client->search('products', 'test');
})->throws(MeiliUnavailableException::class);

it('redacts sensitive API keys in exception messages', function () {
    Http::fake([
        'http://127.0.0.1:7700/indexes/products/search' => Http::response([
            'message' => 'Unauthorized request with key admin-key-placeholder-32-chars-long!',
        ], 401),
    ]);

    $client = new MeiliClient();

    try {
        $client->search('products', 'test');
        test()->fail('Expected MeiliRejectedException');
    } catch (MeiliRejectedException $e) {
        expect($e->getMessage())->not->toContain('admin-key-placeholder-32-chars-long!')
            ->and($e->getMessage())->not->toContain('search-key-placeholder-32-chars-long!')
            ->and($e->getMessage())->toContain('[REDACTED]');
    }
});
