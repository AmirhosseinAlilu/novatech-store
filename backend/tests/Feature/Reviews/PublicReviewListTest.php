<?php

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function productWithReviews(array $reviews = []): Product
{
    $product = reviewableProduct();
    foreach ($reviews as $r) {
        Review::factory()->forProduct($product)->create($r);
    }
    return $product;
}

// —— visibility ————————————————————————————————————————————————————

it('shows only approved reviews', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'rating' => 5],
        ['status' => 'pending', 'rating' => 5],
        ['status' => 'rejected', 'rating' => 1],
    ]);

    $this->getJson("/api/v1/products/{$product->slug}/reviews")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

// —— sort & filter —————————————————————————————————————————————————

it('sorts newest first by default', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'created_at' => now()->subDays(3)],
        ['status' => 'approved', 'created_at' => now()->subDays(1)],
        ['status' => 'approved', 'created_at' => now()->subDays(2)],
    ]);

    $data = $this->getJson("/api/v1/products/{$product->slug}/reviews")->json('data');
    expect($data[0]['created_at'])->toBeGreaterThan($data[2]['created_at']);
});

it('sorts by rating descending', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'rating' => 1],
        ['status' => 'approved', 'rating' => 5],
        ['status' => 'approved', 'rating' => 3],
    ]);

    $data = $this->getJson("/api/v1/products/{$product->slug}/reviews?sort=rating_desc")->json('data');
    expect($data[0]['rating'])->toBe(5)
        ->and($data[2]['rating'])->toBe(1);
});

it('rejects an invalid sort', function () {
    $product = reviewableProduct();
    $this->getJson("/api/v1/products/{$product->slug}/reviews?sort=injected")
        ->assertUnprocessable();
});

it('filters by rating', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'rating' => 5],
        ['status' => 'approved', 'rating' => 3],
        ['status' => 'approved', 'rating' => 1],
    ]);

    $this->getJson("/api/v1/products/{$product->slug}/reviews?rating=5")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.rating', 5);
});

it('filters to reviews with images', function () {
    $product = productWithReviews([
        ['status' => 'approved'],
        ['status' => 'approved'],
    ]);
    $product->reviews->first()->images()->create([
        'path' => 'reviews/x.jpg', 'thumb_path' => 'reviews/x-t.jpg', 'width' => 100, 'height' => 100,
    ]);

    $this->getJson("/api/v1/products/{$product->slug}/reviews?with_images=1")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters to verified purchases', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'is_verified_purchase' => true],
        ['status' => 'approved', 'is_verified_purchase' => false],
    ]);

    $this->getJson("/api/v1/products/{$product->slug}/reviews?verified=1")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_verified_purchase', true);
});

// —— privacy ——————————————————————————————————————————————————————

it('exposes only a display_name for the author', function () {
    $product = productWithReviews([
        ['status' => 'approved'],
    ]);
    $product->reviews->first()->user->update(['name' => 'Alex Morgan', 'email' => 'test@example.com']);

    $response = $this->getJson("/api/v1/products/{$product->slug}/reviews");

    $response->assertOk()
        ->assertJsonPath('data.0.author.display_name', 'Alex M.')
        ->assertJsonMissingPath('data.0.author.id')
        ->assertJsonMissingPath('data.0.author.email')
        ->assertJsonMissingPath('data.0.author.phone');
});

it('formats a single-word name', function () {
    $product = productWithReviews([
        ['status' => 'approved'],
    ]);
    $product->reviews->first()->user->update(['name' => 'Alex']);

    $this->getJson("/api/v1/products/{$product->slug}/reviews")
        ->assertJsonPath('data.0.author.display_name', 'Alex');
});

// —— summary ——————————————————————————————————————————————————————

it('carries the summary in meta', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'rating' => 5],
        ['status' => 'approved', 'rating' => 4],
        ['status' => 'approved', 'rating' => 4],
        ['status' => 'approved', 'rating' => 4, 'is_verified_purchase' => true],
    ]);
    $product->reviews->first()->images()->create([
        'path' => 'reviews/x.jpg', 'thumb_path' => 'reviews/x-t.jpg', 'width' => 1, 'height' => 1,
    ]);

    $response = $this->getJson("/api/v1/products/{$product->slug}/reviews");

    $summary = $response->json('meta.summary');
    expect($summary['average'])->toBe(4.25)
        ->and($summary['count'])->toBe(4)
        ->and($summary['distribution']['5'])->toBe(1)
        ->and($summary['distribution']['4'])->toBe(3)
        ->and($summary['verified_count'])->toBe(1)
        ->and($summary['with_images_count'])->toBe(1);
});

it('ignores pending and rejected in the summary', function () {
    $product = productWithReviews([
        ['status' => 'approved', 'rating' => 5],
        ['status' => 'pending', 'rating' => 1],
        ['status' => 'rejected', 'rating' => 1],
    ]);

    $summary = $this->getJson("/api/v1/products/{$product->slug}/reviews")->json('meta.summary');
    expect($summary['average'])->toBe(5)
        ->and($summary['count'])->toBe(1);
});

// —— pagination & guard ——————————————————————————————————————————————

it('paginates the list', function () {
    $product = productWithReviews(array_fill(0, 12, ['status' => 'approved', 'rating' => 5]));

    $response = $this->getJson("/api/v1/products/{$product->slug}/reviews?per_page=10");

    $response->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 12)
        ->assertJsonPath('meta.last_page', 2);
});

it('caps per_page at 30', function () {
    $product = productWithReviews(array_fill(0, 5, ['status' => 'approved']));

    $this->getJson("/api/v1/products/{$product->slug}/reviews?per_page=99")
        ->assertOk()
        ->assertJsonPath('meta.per_page', 30);
});

it('does not N+1 on the list', function () {
    $product = productWithReviews(array_fill(0, 10, ['status' => 'approved']));

    DB::enableQueryLog();
    $this->getJson("/api/v1/products/{$product->slug}/reviews?per_page=30");
    $count = count(DB::getQueryLog());

    expect($count)->toBeLessThan(15);
});
