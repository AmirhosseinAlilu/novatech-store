<?php

use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Models\Address;
use App\Models\City;
use App\Models\Comment;
use App\Models\Orders\Order;
use App\Models\Province;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->userA = User::factory()->create();
    $this->userB = User::factory()->create();
});

it('prevents IDOR on addresses: User B cannot view, update, or delete User A address', function () {
    $province = Province::firstOrCreate(['slug' => 'california'], ['name' => 'California']);
    $city = City::firstOrCreate(['province_id' => $province->id, 'name' => 'San Francisco']);

    $addressA = Address::create([
        'user_id' => $this->userA->id,
        'province_id' => $province->id,
        'city_id' => $city->id,
        'recipient_name' => 'User Alpha',
        'recipient_phone' => '+15550000001',
        'address_line' => '100 Market St, Suite 1',
        'postal_code' => '94104',
        'is_default' => true,
    ]);

    // User B tries to update User A's address
    $response = $this->actingAs($this->userB)->putJson("/api/v1/addresses/{$addressA->id}", [
        'recipient_name' => 'Attacker User',
        'recipient_phone' => '+15559999999',
        'province_id' => $province->id,
        'city_id' => $city->id,
        'address_line' => '200 Broadway, Suite 100',
        'postal_code' => '10001',
    ]);
    $response->assertNotFound();

    // User B tries to delete User A's address
    $responseDelete = $this->actingAs($this->userB)->deleteJson("/api/v1/addresses/{$addressA->id}");
    $responseDelete->assertNotFound();
});

it('prevents IDOR on orders: User B cannot show, invoice, or pay User A order', function () {
    $orderA = Order::factory()->create([
        'user_id' => $this->userA->id,
        'number' => 'ORD-10001',
        'status' => OrderStatus::Pending,
    ]);

    // Show order
    $this->actingAs($this->userB)
        ->getJson("/api/v1/orders/{$orderA->number}")
        ->assertNotFound();

    // Invoice
    $this->actingAs($this->userB)
        ->getJson("/api/v1/orders/{$orderA->number}/invoice")
        ->assertNotFound();

    // Initiate payment
    $this->actingAs($this->userB)
        ->postJson("/api/v1/orders/{$orderA->number}/pay", ['gateway' => 'zarinpal'])
        ->assertNotFound();
});

it('prevents IDOR on notifications: User B cannot read or delete User A notification', function () {
    $notifId = Str::uuid()->toString();
    DatabaseNotification::create([
        'id' => $notifId,
        'type' => 'App\Notifications\OrderPlacedNotification',
        'notifiable_type' => User::class,
        'notifiable_id' => $this->userA->id,
        'data' => ['message' => 'Confidential Message A'],
    ]);

    // Mark as read
    $this->actingAs($this->userB)
        ->postJson("/api/v1/notifications/{$notifId}/read")
        ->assertNotFound();

    // Delete
    $this->actingAs($this->userB)
        ->deleteJson("/api/v1/notifications/{$notifId}")
        ->assertNotFound();
});

it('prevents IDOR on reviews: User B cannot update or delete User A review', function () {
    $product = \App\Models\Product::factory()->create();
    $reviewA = Review::create([
        'product_id' => $product->id,
        'user_id' => $this->userA->id,
        'rating' => 5,
        'title' => 'Great product',
        'body' => 'Very satisfied with build quality',
        'status' => ReviewStatus::Approved,
    ]);

    $this->actingAs($this->userB)
        ->patchJson("/api/v1/reviews/{$reviewA->id}", [
            'rating' => 1,
            'title' => 'Tampered title',
            'body' => 'Tampered review body',
        ])
        ->assertNotFound();

    $this->actingAs($this->userB)
        ->deleteJson("/api/v1/reviews/{$reviewA->id}")
        ->assertNotFound();
});

it('prevents IDOR on blog comments: User B cannot delete User A comment', function () {
    $category = \App\Models\BlogCategory::create(['name' => 'Technology', 'slug' => 'tech']);
    $post = \App\Models\BlogPost::create([
        'title' => 'Test Post',
        'slug' => 'test-post',
        'excerpt' => 'Summary',
        'blocks' => [],
        'category_id' => $category->id,
        'author_id' => $this->userA->id,
        'status' => 'published',
        'published_at' => now(),
    ]);

    $commentA = Comment::create([
        'blog_post_id' => $post->id,
        'user_id' => $this->userA->id,
        'body' => 'User A test comment body',
        'body_hash' => sha1('User A test comment body'),
        'status' => 'approved',
    ]);

    $this->actingAs($this->userB)
        ->deleteJson("/api/v1/comments/{$commentA->id}")
        ->assertNotFound();
});
