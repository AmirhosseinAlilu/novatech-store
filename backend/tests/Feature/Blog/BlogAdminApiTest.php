<?php

use App\Models\AuditLog;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Comment;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(AdminPermissionsSeeder::class);

    $this->blogAdmin = User::factory()->create(['role' => 'support']);
    $blogPerm = Permission::where('name', 'blog.manage')->first();
    $commentPerm = Permission::where('name', 'comments.moderate')->first();
    $this->blogAdmin->permissions()->attach([$blogPerm->id, $commentPerm->id]);

    $this->normalUser = User::factory()->create(['role' => 'customer']);
});

test('admin permissions gate blog and comment operations', function (): void {
    // Customer gets 403
    $this->actingAs($this->normalUser)
        ->getJson(route('api.v1.admin.blog.posts.index'))
        ->assertForbidden();

    // Staff with blog.manage gets 200
    $this->actingAs($this->blogAdmin)
        ->getJson(route('api.v1.admin.blog.posts.index'))
        ->assertOk();
});

test('admin can create, update, publish, unpublish, and soft-delete blog posts', function (): void {
    $category = BlogCategory::factory()->create();
    $tag = BlogTag::factory()->create();

    // 1. Create post
    $createRes = $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.store'), [
            'category_id' => $category->id,
            'title' => 'Sample New Blog Post Title',
            'slug' => 'test-new-post',
            'excerpt' => 'Short article summary displayed on blog cards',
            'blocks' => [
                [
                    'type' => 'heading',
                    'data' => [
                        'level' => 2,
                        'text' => 'First Article Section',
                    ],
                ],
                [
                    'type' => 'paragraph',
                    'data' => [
                        'text' => 'This is a sample paragraph body under test.',
                    ],
                ],
                [
                    'type' => 'quote',
                    'data' => [
                        'text' => 'An inspiring engineering quote',
                        'cite' => 'Quote Author',
                    ],
                ],
            ],
            'status' => 'draft',
            'tag_ids' => [$tag->id],
        ])
        ->assertCreated();

    $postId = $createRes->json('data.id');
    expect($postId)->not->toBeNull();
    expect($createRes->json('data.blocks.0.data.id'))->toBe('heading-first-article-section');
    expect($createRes->json('data.reading_minutes'))->toBe(1);

    // Audit log was recorded
    expect(AuditLog::where('action', 'blog.post_created')->where('entity_id', $postId)->exists())->toBeTrue();

    // 2. Publish post
    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.publish', $postId))
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    // 3. Unpublish post
    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.unpublish', $postId))
        ->assertOk()
        ->assertJsonPath('data.status', 'draft');

    // 4. Update post
    $this->actingAs($this->blogAdmin)
        ->putJson(route('api.v1.admin.blog.posts.update', $postId), [
            'title' => 'Updated Post Title',
            'slug' => 'test-new-post',
            'blocks' => [
                [
                    'type' => 'paragraph',
                    'data' => ['text' => 'Updated article body text'],
                ],
            ],
            'status' => 'draft',
        ])
        ->assertOk()
        ->assertJsonPath('data.title', 'Updated Post Title');

    // 5. Delete and restore
    $this->actingAs($this->blogAdmin)
        ->deleteJson(route('api.v1.admin.blog.posts.destroy', $postId))
        ->assertOk();

    expect(BlogPost::where('id', $postId)->exists())->toBeFalse();
    expect(BlogPost::withTrashed()->where('id', $postId)->exists())->toBeTrue();

    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.restore', $postId))
        ->assertOk();

    expect(BlogPost::where('id', $postId)->exists())->toBeTrue();
});

test('block validation rejects invalid blocks, excessive count, and unknown types', function (): void {
    // Unknown block type
    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.store'), [
            'title' => 'Invalid block test',
            'blocks' => [
                ['type' => 'video_embed', 'data' => ['url' => 'https://example.com']],
            ],
            'status' => 'draft',
        ])
        ->assertUnprocessable();

    // Exceeding 150 blocks
    $tooManyBlocks = array_fill(0, 151, [
        'type' => 'paragraph',
        'data' => ['text' => 'Sample paragraph'],
    ]);

    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.store'), [
            'title' => 'Too many blocks test',
            'blocks' => $tooManyBlocks,
            'status' => 'draft',
        ])
        ->assertUnprocessable();
});

test('admin category deletion is blocked with 409 when category contains posts', function (): void {
    $category = BlogCategory::factory()->create();
    BlogPost::factory()->create(['category_id' => $category->id]);

    $this->actingAs($this->blogAdmin)
        ->deleteJson(route('api.v1.admin.blog.categories.destroy', $category->id))
        ->assertStatus(409)
        ->assertJsonPath('error', 'category_not_empty');

    expect(BlogCategory::where('id', $category->id)->exists())->toBeTrue();
});

test('admin comment moderation queue approves, rejects with reason, updates post comments_count, and bulk moderates', function (): void {
    $post = BlogPost::factory()->create([
        'status' => 'published',
        'published_at' => now()->subDay(),
        'comments_count' => 0,
    ]);

    $comment1 = Comment::factory()->pending()->create(['blog_post_id' => $post->id]);
    $comment2 = Comment::factory()->pending()->create(['blog_post_id' => $post->id]);

    // 1. List queue with counts
    $listRes = $this->actingAs($this->blogAdmin)
        ->getJson(route('api.v1.admin.comments.index'))
        ->assertOk();

    expect($listRes->json('meta.counts.pending'))->toBeGreaterThanOrEqual(2);

    // 2. Approve comment1
    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.comments.approve', $comment1->id))
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    expect($comment1->fresh()->status)->toBe('approved');
    expect($post->fresh()->comments_count)->toBe(1);

    // Idempotent approve (calling again does not double increment)
    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.comments.approve', $comment1->id))
        ->assertOk();
    expect($post->fresh()->comments_count)->toBe(1);

    // 3. Reject comment2 (reason is required)
    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.comments.reject', $comment2->id), [])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'reason');

    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.comments.reject', $comment2->id), [
            'reason' => 'Off-topic comment unrelated to article',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Off-topic comment unrelated to article');

    expect($comment2->fresh()->status)->toBe('rejected');

    // 4. Bulk moderation
    $c3 = Comment::factory()->pending()->create(['blog_post_id' => $post->id]);
    $c4 = Comment::factory()->pending()->create(['blog_post_id' => $post->id]);

    $bulkRes = $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.comments.bulk'), [
            'action' => 'approve',
            'ids' => [$c3->id, $c4->id],
        ])
        ->assertOk();

    expect($bulkRes->json('processed'))->toBe(2);
    expect($c3->fresh()->status)->toBe('approved');
    expect($c4->fresh()->status)->toBe('approved');
    expect($post->fresh()->comments_count)->toBe(3);
});

test('admin can upload featured image using image processor blog profile', function (): void {
    Storage::fake('public');

    $post = BlogPost::factory()->create();
    $image = UploadedFile::fake()->image('featured-cover.jpg', 1600, 900);

    $this->actingAs($this->blogAdmin)
        ->postJson(route('api.v1.admin.blog.posts.featured-image', $post->id), [
            'image' => $image,
            'alt' => 'Sample cover image',
        ])
        ->assertOk()
        ->assertJsonStructure(['data' => ['path', 'url', 'alt']]);

    expect($post->fresh()->featured_image_path)->not->toBeNull();
    expect($post->fresh()->featured_image_alt)->toBe('Sample cover image');
    Storage::disk('public')->assertExists($post->fresh()->featured_image_path);
});
