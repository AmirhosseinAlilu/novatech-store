<?php

use App\Jobs\LogSearchTerm;
use App\Models\Product;
use App\Models\SearchHistory;
use App\Models\SearchTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('search_histories')->delete();
    DB::table('search_terms')->delete();
    DB::table('order_items')->delete();
    DB::table('product_variants')->delete();
    DB::table('products')->delete();
    DB::table('categories')->delete();
    DB::table('brands')->delete();
    DB::table('users')->delete();
});

it('returns suggestions for a valid term', function () {
    Product::factory()->active()->create(['name' => 'Samsung Smartphone']);

    $this->getJson('/api/v1/search/suggestions?q=Sam')
        ->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => ['products', 'taxonomy', 'popular'],
            'errors',
        ]);
});

it('rejects a one-character suggestion query', function () {
    $this->getJson('/api/v1/search/suggestions?q=x')->assertUnprocessable();
});

it('caps suggestions at the configured limits', function () {
    for ($i = 0; $i < 8; $i++) {
        Product::factory()->active()->create(['name' => "test product {$i}"]);
    }

    $response = $this->getJson('/api/v1/search/suggestions?q=test');
    expect($response->json('data.products'))->toHaveCount(5);
});

it('serves popular searches ordered by count', function () {
    SearchTerm::query()->create(['normalized_term' => 'a', 'term' => 'a', 'searches_count' => 5]);
    SearchTerm::query()->create(['normalized_term' => 'b', 'term' => 'b', 'searches_count' => 10]);
    SearchTerm::query()->create(['normalized_term' => 'c', 'term' => 'c', 'searches_count' => 3]);

    $terms = $this->getJson('/api/v1/search/popular')->json('data.*.term');

    expect($terms[0])->toBe('b')->and($terms)->toHaveCount(3);
});

it('answers 401 to a guest asking for search history', function () {
    $this->getJson('/api/v1/search/history')->assertUnauthorized();
});

it('serves only the signed-in user\'s history', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    SearchHistory::query()->create(['user_id' => $user->id, 'normalized_term' => 'mine', 'term' => 'mine', 'search_count' => 1, 'last_searched_at' => now()]);
    SearchHistory::query()->create(['user_id' => $other->id, 'normalized_term' => 'theirs', 'term' => 'theirs', 'search_count' => 1, 'last_searched_at' => now()]);

    $this->actingAs($user)->getJson('/api/v1/search/history')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.term', 'mine');
});

it('deletes only the caller\'s own history entry', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $mine = SearchHistory::query()->create(['user_id' => $user->id, 'normalized_term' => 'mine', 'term' => 'mine', 'search_count' => 1, 'last_searched_at' => now()]);
    $theirs = SearchHistory::query()->create(['user_id' => $other->id, 'normalized_term' => 'theirs', 'term' => 'theirs', 'search_count' => 1, 'last_searched_at' => now()]);

    $this->actingAs($user)->deleteJson("/api/v1/search/history/{$mine->id}")->assertOk();

    // Another user's row answers 404 — the probe learns nothing about which
    // history entries exist for someone else.
    $this->actingAs($user)->deleteJson("/api/v1/search/history/{$theirs->id}")->assertNotFound();
    expect(SearchHistory::query()->find($theirs->id))->not->toBeNull();
});

it('clears only the caller\'s own history', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    SearchHistory::query()->create(['user_id' => $user->id, 'normalized_term' => 'a', 'term' => 'a', 'search_count' => 1, 'last_searched_at' => now()]);
    SearchHistory::query()->create(['user_id' => $user->id, 'normalized_term' => 'b', 'term' => 'b', 'search_count' => 1, 'last_searched_at' => now()]);
    SearchHistory::query()->create(['user_id' => $other->id, 'normalized_term' => 'c', 'term' => 'c', 'search_count' => 1, 'last_searched_at' => now()]);

    $this->actingAs($user)->deleteJson('/api/v1/search/history')->assertOk();

    expect(SearchHistory::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(SearchHistory::query()->where('user_id', $other->id)->count())->toBe(1);
});

it('upserts a search term atomically on repeated searches', function () {
    $job = new LogSearchTerm('test query', null);
    $job->handle();
    $job->handle();

    $term = SearchTerm::query()->where('normalized_term', 'test query')->sole();
    expect($term->searches_count)->toBe(2);
});

it('writes per-user history for a signed-in search', function () {
    $user = User::factory()->create();

    $job = new LogSearchTerm('test query', $user->id);
    $job->handle();

    $history = SearchHistory::query()->where('user_id', $user->id)->sole();
    expect($history->term)->toBe('test query');
});
