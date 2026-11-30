<?php

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('products')->delete();
    DB::table('categories')->delete();
});

it('requires at least 2 products', function () {
    $this->getJson('/api/v1/compare?ids=1')
        ->assertStatus(422);
});

it('requires at most 4 products', function () {
    $this->getJson('/api/v1/compare?ids=1,2,3,4,5')
        ->assertStatus(422);
});

it('rejects products in different categories', function () {
    $cat1 = Category::factory()->create();
    $cat2 = Category::factory()->create();

    $p1 = Product::factory()->active()->create();
    $p1->categories()->attach($cat1->id);
    $p2 = Product::factory()->active()->create();
    $p2->categories()->attach($cat2->id);

    $this->getJson("/api/v1/compare?ids={$p1->id},{$p2->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.code', 'incompatible_categories');
});

it('serves products in the same category', function () {
    $cat = Category::factory()->create();

    $p1 = Product::factory()->active()->create();
    $p1->categories()->attach($cat->id);
    $p2 = Product::factory()->active()->create();
    $p2->categories()->attach($cat->id);

    $response = $this->getJson("/api/v1/compare?ids={$p1->id},{$p2->id}");

    $response->assertOk()
        ->assertJsonPath('data.products.0.id', $p1->id)
        ->assertJsonPath('data.products.1.id', $p2->id)
        ->assertJsonStructure(['data' => ['products', 'rows']]);
});

it('omits unpublished ids and reports them', function () {
    $cat = Category::factory()->create();

    $p1 = Product::factory()->active()->create();
    $p1->categories()->attach($cat->id);
    $p2 = Product::factory()->active()->create();
    $p2->categories()->attach($cat->id);
    $draft = Product::factory()->draft()->create();

    $this->getJson("/api/v1/compare?ids={$p1->id},{$p2->id},{$draft->id}")
        ->assertOk()
        ->assertJsonPath('meta.missing_ids', [$draft->id]);
});

it('collapses duplicate ids', function () {
    $cat = Category::factory()->create();
    $p1 = Product::factory()->active()->create();
    $p1->categories()->attach($cat->id);
    $p2 = Product::factory()->active()->create();
    $p2->categories()->attach($cat->id);

    $this->getJson("/api/v1/compare?ids={$p1->id},{$p1->id},{$p2->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.products');
});

it('returns rows with is_different flag', function () {
    $cat = Category::factory()->create();
    $p1 = Product::factory()->active()->create(['min_price_cents' => 1000]);
    $p1->categories()->attach($cat->id);
    $p2 = Product::factory()->active()->create(['min_price_cents' => 1000]);
    $p2->categories()->attach($cat->id);

    $response = $this->getJson("/api/v1/compare?ids={$p1->id},{$p2->id}");

    $priceRow = collect($response->json('data.rows'))->firstWhere('key', 'price');
    expect($priceRow['is_different'])->toBeFalse();

    $ratingRow = collect($response->json('data.rows'))->firstWhere('key', 'rating');
    expect($ratingRow)->not->toBeNull();
});
