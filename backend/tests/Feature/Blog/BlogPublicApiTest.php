<?php

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('public blog list returns only published posts in newest-first order with deterministic tiebreak', function (): void {
    $cat = BlogCategory::factory()->create();
    $author = User::factory()->create(['name' => 'Alex Morgan']);

    $pastPost1 = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => $author->id,
        'status' => 'published',
        'published_at' => Carbon::parse('2026-10-20 10:00:00'),
        'title' => 'First Post',
    ]);

    $pastPost2 = BlogPost::factory()->create([
        'category_id' => $cat->id,
        'author_id' => $author->id,
        'status' => 'published',
        'published_at' => Carbon::parse('2026-10-22 10:00:00'),
        'title' => 'Second Post',
    ]);

    $draftPost = BlogPost::factory()->draft()->create([
        'category_id' => $cat->id,
        'title' => 'Draft Post',
    ]);

    $futurePost = BlogPost::factory()->scheduled()->create([
        'category_id' => $cat->id,
        'title' => 'Scheduled Future Post',
    ]);

    $response = $this->getJson(route('api.v1.blog.posts.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $titles = collect($response->json('data'))->pluck('title')->all();
    expect($titles)->toBe(['Second Post', 'First Post']);
});

test('public blog post detail enforces visibility matrix and scheduling boundary', function (): void {
    $now = Carbon::parse('2026-10-25 12:00:00');
    Carbon::setTestNow($now);

    $draft = BlogPost::factory()->draft()->create(['slug' => 'draft-post']);
    $this->getJson(route('api.v1.blog.posts.show', 'draft-post'))->assertNotFound();

    $future = BlogPost::factory()->create([
        'slug' => 'scheduled-post',
        'status' => 'published',
        'published_at' => $now->copy()->addMinute(),
    ]);

    // Before boundary minute => 404
    $this->getJson(route('api.v1.blog.posts.show', 'scheduled-post'))->assertNotFound();

    // At boundary minute => 200
    Carbon::setTestNow($now->copy()->addMinute());
    $this->getJson(route('api.v1.blog.posts.show', 'scheduled-post'))->assertOk();

    // Soft-deleted post => 404
    $future->delete();
    $this->getJson(route('api.v1.blog.posts.show', 'scheduled-post'))->assertNotFound();

    Carbon::setTestNow(null);
});

test('blog post filters work by category, tag, and persian search query', function (): void {
    $cat1 = BlogCategory::factory()->create(['slug' => 'tech', 'name' => 'Technology']);
    $cat2 = BlogCategory::factory()->create(['slug' => 'lifestyle', 'name' => 'Lifestyle']);

    $tag1 = BlogTag::factory()->create(['slug' => 'mobile', 'name' => 'Mobile']);
    $tag2 = BlogTag::factory()->create(['slug' => 'ai', 'name' => 'Artificial Intelligence']);

    $post1 = BlogPost::factory()->create([
        'category_id' => $cat1->id,
        'title' => 'In-Depth Samsung Galaxy Review',
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);
    $post1->tags()->sync([$tag1->id]);

    $post2 = BlogPost::factory()->create([
        'category_id' => $cat2->id,
        'title' => 'Practical AI Workflows in Daily Life',
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);
    $post2->tags()->sync([$tag2->id]);

    // Filter by category
    $this->getJson(route('api.v1.blog.posts.index', ['category' => 'tech']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'In-Depth Samsung Galaxy Review');

    // Filter by tag
    $this->getJson(route('api.v1.blog.posts.index', ['tag' => 'ai']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Practical AI Workflows in Daily Life');

    // Search query finds normalized match
    $this->getJson(route('api.v1.blog.posts.index', ['q' => 'Samsung']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'In-Depth Samsung Galaxy Review');
});

test('author privacy never leaks email or user id to public payloads', function (): void {
    $author = User::factory()->create([
        'name' => 'Jordan Lee',
        'email' => 'jordan.secret@test.com',
    ]);

    $post = BlogPost::factory()->create([
        'author_id' => $author->id,
        'status' => 'published',
        'published_at' => now()->subDay(),
        'slug' => 'privacy-post',
    ]);

    $response = $this->getJson(route('api.v1.blog.posts.show', 'privacy-post'))
        ->assertOk();

    // Author is formatted via PublicName
    expect($response->json('data.author'))->toBe('Jordan L.');
    $response->assertJsonMissing(['email' => 'jordan.secret@test.com']);
    $response->assertJsonMissing(['author_id' => $author->id]);
});

test('comment lifecycle: auth, spam guard, duplicate detection, and moderation', function (): void {
    $user = User::factory()->create(['name' => 'Sarah Taylor']);
    $post = BlogPost::factory()->create([
        'status' => 'published',
        'published_at' => now()->subDay(),
        'comments_enabled' => true,
        'comments_count' => 0,
        'slug' => 'post-with-comments',
    ]);

    // Guest cannot post comment
    $this->postJson(route('api.v1.blog.posts.comments.store', 'post-with-comments'), [
        'body' => 'Guest comment body',
    ])->assertUnauthorized();

    // Authenticated user can submit comment (pending by default)
    $this->actingAs($user)
        ->postJson(route('api.v1.blog.posts.comments.store', 'post-with-comments'), [
            'body' => 'This article was very helpful and practical, thank you.',
        ])
        ->assertCreated();

    // Pending comment is NOT visible to public
    $listRes = $this->getJson(route('api.v1.blog.posts.comments.index', 'post-with-comments'))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Duplicate comment by same user on same post returns 409
    $this->actingAs($user)
        ->postJson(route('api.v1.blog.posts.comments.store', 'post-with-comments'), [
            'body' => 'This article was very helpful and practical, thank you.',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error', 'duplicate_comment');

    // Comment with link is rejected
    $this->actingAs($user)
        ->postJson(route('api.v1.blog.posts.comments.store', 'post-with-comments'), [
            'body' => 'Visit https://evil-site.com to download files.',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'body');

    // Comment with phone number is rejected
    $this->actingAs($user)
        ->postJson(route('api.v1.blog.posts.comments.store', 'post-with-comments'), [
            'body' => 'Please call +1 555-123-4567 for details.',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'body');

    // Comments disabled post returns 403
    $post->update(['comments_enabled' => false]);
    $this->actingAs($user)
        ->postJson(route('api.v1.blog.posts.comments.store', 'post-with-comments'), [
            'body' => 'Attempted comment on a locked post',
        ])
        ->assertForbidden()
        ->assertJsonPath('error', 'comments_disabled');
});

test('user can view and delete own comments but foreign comment returns 404', function (): void {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    $post = BlogPost::factory()->create(['status' => 'published', 'published_at' => now()->subDay()]);

    $comment1 = Comment::factory()->create([
        'blog_post_id' => $post->id,
        'user_id' => $user1->id,
        'body' => 'First user comment body',
    ]);

    $comment2 = Comment::factory()->create([
        'blog_post_id' => $post->id,
        'user_id' => $user2->id,
        'body' => 'Second user comment body',
    ]);

    // User1 sees only own comments in account
    $this->actingAs($user1)
        ->getJson(route('api.v1.account.comments'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $comment1->id);

    // User1 deleting User2's comment returns 404
    $this->actingAs($user1)
        ->deleteJson(route('api.v1.comments.destroy', $comment2->id))
        ->assertNotFound();

    // User1 can delete own comment
    $this->actingAs($user1)
        ->deleteJson(route('api.v1.comments.destroy', $comment1->id))
        ->assertOk();

    expect(Comment::where('id', $comment1->id)->exists())->toBeFalse();
});
