<?php

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function submitReview(array $overrides = [], ?User $user = null, ?Product $product = null, array $files = [])
{
    $product ??= reviewableProduct();
    $user ??= User::factory()->create();
    test()->actingAs($user, 'web');

    $payload = array_merge([
        'rating' => 4,
        'title' => 'Great quality',
        'body' => 'Works well and matches the product photos.',
    ], $overrides);

    $request = ['rating' => $payload['rating'], 'title' => $payload['title'], 'body' => $payload['body']];
    if ($files !== []) {
        $request['images'] = $files;
    }

    return test()->post("/api/v1/products/{$product->slug}/reviews", $request, [
        'Accept' => 'application/json',
        'Content-Type' => 'multipart/form-data',
    ]);
}

// —— auth ——————————————————————————————————————————————————————————

it('requires authentication', function () {
    $product = reviewableProduct();

    $this->postJson("/api/v1/products/{$product->slug}/reviews", [
        'rating' => 4, 'body' => 'Sample review body text.',
    ])->assertUnauthorized();
});

// —— purchase gate ————————————————————————————————————————————————

it('refuses a user who did not buy the product', function () {
    $product = reviewableProduct();

    submitReview(product: $product)
        ->assertForbidden();
});

it('refuses a product that is not published', function () {
    $product = Product::factory()->draft()->create();
    $product->slug = 'x';
    $product->save();

    submitReview(product: $product)
        ->assertNotFound();
});

// —— validation ————————————————————————————————————————————————————

it('rejects a rating outside 1–5', function (int $rating) {
    [$user] = reviewerWithPurchase(reviewableProduct());
    $product = \App\Models\Orders\Order::first()->items->first()->product;

    submitReview(['rating' => $rating], $user, $product)
        ->assertUnprocessable();
})->with([0, 6]);

it('rejects a short body', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(['body' => 'ok'], $user, $product)
        ->assertUnprocessable();
});

it('rejects a body over the max', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(['body' => str_repeat('Good item ', 300)], $user, $product)
        ->assertUnprocessable();
});

it('rejects a title over the max', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(['title' => str_repeat('Title ', 50)], $user, $product)
        ->assertUnprocessable();
});

it('rejects a body carrying a link', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(['body' => 'Bought this product from shop.com today'], $user, $product)
        ->assertUnprocessable();
});

it('does not false-positive on English prose', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(['body' => 'Solid product. Price was $49.90 USD. Order number 12345.'], $user, $product)
        ->assertCreated();
});

it('ignores client-supplied status and ids', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview([
        'status' => 'approved',
        'user_id' => 999,
        'is_verified_purchase' => false,
        'order_id' => 999,
    ], $user, $product)
        ->assertCreated()
        ->assertJsonPath('data.id', Review::first()->id);

    expect(Review::first()->status->value)->toBe('pending')
        ->and(Review::first()->user_id)->toBe($user->id)
        ->and(Review::first()->is_verified_purchase)->toBeTrue();
});

it('is pending by default', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(user: $user, product: $product)->assertCreated();

    expect(Review::first()->status->value)->toBe('pending');
});

it('approves immediately when auto_approve is on and refreshes aggregates', function () {
    config(['shop.reviews.auto_approve' => true]);
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);
    $product->update(['rating_avg' => null, 'rating_count' => 0]);

    submitReview(user: $user, product: $product)->assertCreated();

    expect(Review::first()->status->value)->toBe('approved')
        ->and($product->refresh()->rating_count)->toBe(1)
        ->and($product->rating_avg)->toBe(40);
});

it('prevents a second review for the same product', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    submitReview(user: $user, product: $product)->assertCreated();
    submitReview(user: $user, product: $product)->assertConflict();
});

it('answers the eligibility check', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);

    $response = $this->get("/api/v1/products/{$product->slug}/review-eligibility");

    $response->assertOk()
        ->assertJsonPath('data.can_review', true)
        ->assertJsonPath('data.reason', 'ok')
        ->assertJsonPath('data.limits.body_min', 10)
        ->assertJsonPath('data.limits.max_images', 4);
});

it('returns my_review on the eligibility check when one exists', function () {
    $product = reviewableProduct();
    [$user] = reviewerWithPurchase($product);
    $review = \App\Models\Review::factory()->forProduct($product)->byUser($user)->approved()->create();

    $response = $this->get("/api/v1/products/{$product->slug}/review-eligibility");

    $response->assertOk()
        ->assertJsonPath('data.can_review', false)
        ->assertJsonPath('data.reason', 'already_reviewed')
        ->assertJsonPath('data.my_review.id', $review->id);
});
