<?php

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ownReview(array $attrs = []): Review
{
    $product = reviewableProduct();
    $user = User::factory()->create();
    test()->actingAs($user, 'web');
    return Review::factory()->forProduct($product)->byUser($user)->create($attrs);
}

// —— edit ———————————————————————————————————————————————————————————

it('edits the caller’s own review and re-moderates it', function () {
    $review = ownReview(['status' => 'approved', 'rating' => 4, 'revision' => 1]);

    $this->patchJson("/api/v1/reviews/{$review->id}", [
        'body' => 'Updated review text after purchase.',
    ])->assertOk();

    $review->refresh();
    expect($review->status->value)->toBe('pending')
        ->and($review->revision)->toBe(2)
        ->and($review->moderated_by)->toBeNull()
        ->and($review->approved_at)->toBeNull()
        ->and($review->body)->toBe('Updated review text after purchase.');
});

it('bounces a stranger’s review', function () {
    $review = Review::factory()->create();
    $this->actingAs(User::factory()->create(), 'web');

    // Valid payload so the ownership check is what fails, not validation.
    $this->patchJson("/api/v1/reviews/{$review->id}", ['body' => 'edited body text'])
        ->assertNotFound();
});

// —— delete ————————————————————————————————————————————————————————

it('deletes the caller’s own review', function () {
    $review = ownReview(['status' => 'approved']);

    $this->deleteJson("/api/v1/reviews/{$review->id}")
        ->assertNoContent();

    expect(Review::find($review->id))->toBeNull();
});

it('bounces a stranger’s delete', function () {
    $review = Review::factory()->create();
    $this->actingAs(User::factory()->create(), 'web');

    $this->deleteJson("/api/v1/reviews/{$review->id}")
        ->assertNotFound();
});

// —— the caller's own list ————————————————————————————————————————

it('lists only the caller’s own reviews with their status', function () {
    ownReview(['status' => 'approved']);
    // A second review on a DIFFERENT product — the unique (user, product)
    // index forbids a second review on the same one.
    $otherProduct = \App\Models\Product::factory()->active()->create();
    $user = \App\Models\Review::first()->user;
    \App\Models\Review::factory()->forProduct($otherProduct)->byUser($user)->pending()->create();
    \App\Models\Review::factory()->create(); // someone else's

    $response = $this->getJson('/api/v1/account/reviews');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.author')
        ->assertJsonMissingPath('data.0.moderation_note');
});

it('shows the moderation reason label on a rejected review', function () {
    $review = ownReview(['status' => 'rejected', 'moderation_reason' => 'spam']);

    $response = $this->getJson('/api/v1/account/reviews');

    $response->assertOk()
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.moderation_reason.code', 'spam')
        ->assertJsonPath('data.0.moderation_reason.label', 'Promotional content or spam');
});

// —— aggregates after edit/delete ————————————————————————————————

it('drops the edited review from aggregates', function () {
    $review = ownReview(['status' => 'approved']);
    $product = $review->product;
    $product->update(['rating_avg' => 4.5, 'rating_count' => 1]);

    $this->patchJson("/api/v1/reviews/{$review->id}", ['rating' => 5]);

    expect($product->refresh()->rating_count)->toBe(0)
        ->and($product->rating_avg)->toBeNull();
});

it('refreshes aggregates on delete', function () {
    $review = ownReview(['status' => 'approved']);
    $product = $review->product;
    $product->update(['rating_avg' => 4.0, 'rating_count' => 1]);

    $this->deleteJson("/api/v1/reviews/{$review->id}");

    expect($product->refresh()->rating_count)->toBe(0)
        ->and($product->rating_avg)->toBeNull();
});
