<?php

use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

function submitWithImages(Product $product, array $files)
{
    [$user] = reviewerWithPurchase($product);
    test()->actingAs($user, 'web');

    $payload = ['rating' => 4, 'body' => 'Sample review body for image upload verification.'];
    if ($files !== []) {
        $payload['images'] = $files;
    }

    return test()->post("/api/v1/products/{$product->slug}/reviews", $payload, [
        'Accept' => 'application/json',
        'Content-Type' => 'multipart/form-data',
    ]);
}

it('rejects more images than the max', function () {
    $product = reviewableProduct();
    submitWithImages($product, array_fill(0, 5, imageFile()))
        ->assertUnprocessable();
});

it('rejects an oversized image', function () {
    config(['shop.reviews.max_image_kb' => 1]);
    $product = reviewableProduct();
    submitWithImages($product, [imageFile()])
        ->assertUnprocessable();
});

it('rejects a php file renamed to jpg', function () {
    $product = reviewableProduct();
    submitWithImages($product, [phpAsJpgFile()])
        ->assertUnprocessable();
});

it('rejects an svg', function () {
    $product = reviewableProduct();
    submitWithImages($product, [svgFile()])
        ->assertUnprocessable();
});

it('rejects a decompression-bomb image', function () {
    $product = reviewableProduct();
    submitWithImages($product, [hugeImageFile()])
        ->assertUnprocessable();
});

it('rejects a too-small image', function () {
    $product = reviewableProduct();
    submitWithImages($product, [tinyImageFile()])
        ->assertUnprocessable();
});

it('stores a valid image with a server-generated name', function () {
    $product = reviewableProduct();
    $response = submitWithImages($product, [imageFile()]);

    $response->assertCreated();

    $review = Review::first();
    expect($review->images)->toHaveCount(1);
    $image = $review->images->first();
    expect($image->path)->toStartWith('reviews/')
        ->toEndWith('.webp')
        ->not->toContain('photo.jpg');
    expect(Storage::disk('public')->exists($image->path))->toBeTrue();
    expect(Storage::disk('public')->exists($image->thumb_path))->toBeTrue();
});

it('creates a thumbnail', function () {
    $product = reviewableProduct();
    submitWithImages($product, [imageFile()])->assertCreated();

    $image = Review::first()->images->first();
    expect($image->thumb_path)->toContain('-thumb');
});

it('rolls back files and the review on a mid-batch failure', function () {
    $product = reviewableProduct();
    $response = submitWithImages($product, [imageFile(), phpAsJpgFile()]);

    $response->assertUnprocessable();
    expect(Review::count())->toBe(0);
    expect(Storage::disk('public')->allFiles('reviews'))->toBe([]);
});

it('removes the image files when the review is deleted', function () {
    $product = reviewableProduct();
    submitWithImages($product, [imageFile()])->assertCreated();

    $review = Review::first();
    $paths = [$review->images->first()->path, $review->images->first()->thumb_path];

    $user = $review->user;
    $this->actingAs($user, 'web')
        ->deleteJson("/api/v1/reviews/{$review->id}")
        ->assertNoContent();

    foreach ($paths as $p) {
        expect(Storage::disk('public')->exists($p))->toBeFalse();
    }
});
