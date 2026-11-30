<?php

use App\Enums\ReviewStatus;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

// —— permission matrix ————————————————————————————————————————————

it('requires authentication for the admin list', function () {
    $this->getJson('/api/v1/admin/reviews')->assertUnauthorized();
});

it('refuses a customer', function () {
    $this->actingAs(User::factory()->create(), 'web');
    $this->getJson('/api/v1/admin/reviews')->assertForbidden();
});

it('refuses a support user without the permission', function () {
    $this->actingAs(User::factory()->support()->create(), 'web');
    $this->getJson('/api/v1/admin/reviews')->assertForbidden();
});

it('allows an admin', function () {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $this->getJson('/api/v1/admin/reviews')->assertOk();
});

it('allows a user with the reviews.moderate permission', function () {
    $user = User::factory()->create();
    $user->permissions()->sync([\App\Models\Permission::firstOrCreate(['name' => 'reviews.moderate'])->id]);
    $this->actingAs($user, 'web');
    $this->getJson('/api/v1/admin/reviews')->assertOk();
});

// —— the queue ————————————————————————————————————————————————————

it('lists pending reviews by default', function () {
    moderator();
    \App\Models\Review::factory()->count(3)->pending()->create();
    \App\Models\Review::factory()->approved()->create();

    $this->getJson('/api/v1/admin/reviews')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('filters by status', function () {
    moderator();
    \App\Models\Review::factory()->approved()->create();
    \App\Models\Review::factory()->pending()->create();

    $this->getJson('/api/v1/admin/reviews?status=approved')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('carries per-status counts', function () {
    moderator();
    \App\Models\Review::factory()->pending()->count(2)->create();
    \App\Models\Review::factory()->approved()->create();
    \App\Models\Review::factory()->rejected()->create();

    $response = $this->getJson('/api/v1/admin/reviews');

    $counts = $response->json('meta.counts');
    expect($counts['pending'])->toBe(2)
        ->and($counts['approved'])->toBe(1)
        ->and($counts['rejected'])->toBe(1);
});

it('searches the body and title', function () {
    moderator();
    \App\Models\Review::factory()->pending()->create(['body' => 'Special review content for search']);
    \App\Models\Review::factory()->pending()->create();

    $this->getJson('/api/v1/admin/reviews?q=Special')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters by rating', function () {
    moderator();
    \App\Models\Review::factory()->pending()->create(['rating' => 5]);
    \App\Models\Review::factory()->pending()->create(['rating' => 1]);

    $this->getJson('/api/v1/admin/reviews?rating=5')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters by product', function () {
    moderator();
    $product = \App\Models\Product::factory()->active()->create();
    \App\Models\Review::factory()->forProduct($product)->pending()->create();
    \App\Models\Review::factory()->pending()->create();

    $this->getJson("/api/v1/admin/reviews?product={$product->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

// —— approve ——————————————————————————————————————————————————————

it('approves a pending review', function () {
    moderator();
    $review = Review::factory()->pending()->create();

    $this->postJson("/api/v1/admin/reviews/{$review->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.moderation.status', 'approved');

    expect($review->refresh()->approved_at)->not->toBeNull()
        ->and($review->status)->toBe(ReviewStatus::Approved);
});

it('is idempotent on re-approve', function () {
    moderator();
    $review = Review::factory()->approved()->create();

    Event::fake([\App\Events\ReviewApproved::class]);
    $auditBefore = \App\Models\AuditLog::count();

    $this->postJson("/api/v1/admin/reviews/{$review->id}/approve")->assertOk();

    Event::assertNotDispatched(\App\Events\ReviewApproved::class);
    expect(\App\Models\AuditLog::count())->toBe($auditBefore);
});

// —— reject ————————————————————————————————————————————————————————

it('rejects a pending review with a reason', function () {
    moderator();
    $review = Review::factory()->pending()->create();

    $this->postJson("/api/v1/admin/reviews/{$review->id}/reject", [
        'reason' => 'spam',
        'note' => 'internal note for the moderator',
    ])->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.moderation.reason', 'spam')
        ->assertJsonPath('data.moderation.note', 'internal note for the moderator');
});

it('requires a reason on reject', function () {
    moderator();
    $review = Review::factory()->pending()->create();

    $this->postJson("/api/v1/admin/reviews/{$review->id}/reject", [])
        ->assertUnprocessable();
});

it('writes an audit row on reject', function () {
    moderator();
    $review = Review::factory()->pending()->create();

    $this->postJson("/api/v1/admin/reviews/{$review->id}/reject", ['reason' => 'offensive']);

    expect(\App\Models\AuditLog::where('action', 'review.reject')->where('entity_id', $review->id)->exists())->toBeTrue();
});

// —— aggregates ———————————————————————————————————————————————————

it('refreshes aggregates on approve', function () {
    moderator();
    $product = \App\Models\Product::factory()->active()->create();
    $product->update(['rating_avg' => null, 'rating_count' => 0]);
    $review = \App\Models\Review::factory()->forProduct($product)->pending()->create(['rating' => 5]);

    $this->postJson("/api/v1/admin/reviews/{$review->id}/approve");

    expect($product->refresh()->rating_avg)->toBe(50)
        ->and($product->rating_count)->toBe(1);
});

it('refreshes aggregates on reject', function () {
    moderator();
    $product = \App\Models\Product::factory()->active()->create();
    $product->update(['rating_avg' => 4.0, 'rating_count' => 1]);
    $review = \App\Models\Review::factory()->forProduct($product)->approved()->create();

    $this->postJson("/api/v1/admin/reviews/{$review->id}/reject", ['reason' => 'spam']);

    expect($product->refresh()->rating_avg)->toBeNull()
        ->and($product->rating_count)->toBe(0);
});
