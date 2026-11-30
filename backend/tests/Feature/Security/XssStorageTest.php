<?php

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Comment;
use App\Models\Product;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('strips script tags and malicious html from blog comments before storage', function () {
    $category = BlogCategory::create(['name' => 'Technology', 'slug' => 'tech-xss']);
    $post = BlogPost::create([
        'title' => 'Security Post',
        'slug' => 'xss-post',
        'excerpt' => 'Security test',
        'blocks' => [],
        'category_id' => $category->id,
        'author_id' => $this->user->id,
        'status' => 'published',
        'published_at' => now(),
    ]);

    $xssPayload = "<script>alert('XSS')</script><img src=x onerror=alert(1)>Clean user comment";

    $response = $this->actingAs($this->user)->postJson("/api/v1/blog/posts/{$post->slug}/comments", [
        'body' => $xssPayload,
    ]);

    $response->assertCreated();
    $comment = Comment::latest('id')->first();

    expect($comment->body)->not->toContain('<script>')
        ->and($comment->body)->not->toContain('<img')
        ->and($comment->body)->toContain('Clean user comment');
});

it('strips html and script payloads from product questions before storage', function () {
    $product = Product::factory()->active()->create();

    $xssPayload = "<script>document.cookie</script>Does this product have a manufacturer warranty?";

    $response = $this->actingAs($this->user)->postJson("/api/v1/products/{$product->slug}/questions", [
        'body' => $xssPayload,
    ]);

    $response->assertCreated();
    $question = Question::latest('id')->first();

    expect($question->body)->not->toContain('<script>')
        ->and($question->body)->toContain('Does this product have a manufacturer warranty?');
});

it('strips html and script payloads from review submissions before storage', function () {
    $product = reviewableProduct();
    reviewerWithPurchase($product, $this->user);

    $xssPayload = "Excellent and high quality product<script>alert('XSS')</script>";

    $response = $this->actingAs($this->user)->postJson("/api/v1/products/{$product->slug}/reviews", [
        'rating' => 4,
        'title' => '<b>Test review</b>',
        'body' => $xssPayload,
    ]);

    $response->assertCreated();
    $review = Review::latest('id')->first();

    expect($review->body)->not->toContain('<script>')
        ->and($review->title)->not->toContain('<b>');
});
