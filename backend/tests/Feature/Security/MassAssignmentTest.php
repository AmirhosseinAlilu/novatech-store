<?php

use App\Enums\ReviewStatus;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\City;
use App\Models\Comment;
use App\Models\Product;
use App\Models\Province;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actor = User::factory()->create();
    $this->victim = User::factory()->create();
});

it('prevents mass assignment of user_id and id when storing addresses', function () {
    $province = Province::firstOrCreate(['slug' => 'california'], ['name' => 'California']);
    $city = City::firstOrCreate(['province_id' => $province->id, 'name' => 'San Francisco']);

    $response = $this->actingAs($this->actor)->postJson('/api/v1/addresses', [
        'id' => 99999,
        'user_id' => $this->victim->id,
        'province_id' => $province->id,
        'city_id' => $city->id,
        'recipient_name' => 'Test User',
        'recipient_phone' => '+15551234567',
        'address_line' => '548 Market Street, Suite 123',
        'postal_code' => '94104',
        'is_default' => true,
    ]);

    $response->assertCreated();
    $createdId = $response->json('data.id');
    expect($createdId)->not->toBe(99999);

    $address = Address::findOrFail($createdId);
    expect($address->user_id)->toBe($this->actor->id)
        ->and($address->user_id)->not->toBe($this->victim->id);
});

it('prevents mass assignment of status and user_id when submitting reviews', function () {
    $product = reviewableProduct();
    reviewerWithPurchase($product, $this->actor);

    $response = $this->actingAs($this->actor)->postJson("/api/v1/products/{$product->slug}/reviews", [
        'id' => 8888,
        'user_id' => $this->victim->id,
        'rating' => 5,
        'title' => 'Review title',
        'body' => 'Excellent product quality and dependable everyday performance.',
        'status' => 'approved',
    ]);

    $response->assertCreated();
    $reviewId = $response->json('data.id');
    expect($reviewId)->not->toBe(8888);

    $review = Review::findOrFail($reviewId);
    expect($review->user_id)->toBe($this->actor->id)
        ->and($review->status)->toBe(ReviewStatus::Pending);
});

it('prevents mass assignment of status and user_id when posting blog comments', function () {
    $category = BlogCategory::create(['name' => 'Tutorials', 'slug' => 'tutorials']);
    $post = BlogPost::create([
        'title' => 'Security Hardening Tutorial',
        'slug' => 'security-tutorial',
        'excerpt' => 'Article summary',
        'blocks' => [],
        'category_id' => $category->id,
        'author_id' => $this->victim->id,
        'status' => 'published',
        'published_at' => now(),
    ]);

    $response = $this->actingAs($this->actor)->postJson("/api/v1/blog/posts/{$post->slug}/comments", [
        'id' => 7777,
        'user_id' => $this->victim->id,
        'body' => 'Customer comment about this tutorial post',
        'status' => 'approved',
    ]);

    $response->assertCreated();
    $commentId = $response->json('data.id');
    expect($commentId)->not->toBe(7777);

    $comment = Comment::findOrFail($commentId);
    expect($comment->user_id)->toBe($this->actor->id)
        ->and($comment->status)->toBe('pending');
});

it('prevents mass assignment of role and active state during customer registration', function () {
    $response = $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/auth/register', [
            'id' => 4444,
            'name' => 'Customer User',
            'email' => 'customer-smuggle@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'admin',
            'is_active' => false,
        ]);

    $response->assertCreated();
    $userId = $response->json('data.id');
    expect($userId)->not->toBe(4444);

    $user = User::findOrFail($userId);
    expect($user->role)->toBe(UserRole::Customer);
});
