<?php

namespace Tests\Feature\Seo;

use App\Enums\ProductStatus;
use App\Models\BlogPost;
use App\Models\Product;
use App\Models\SlugRedirect;
use App\Models\User;
use App\Services\Seo\RedirectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RedirectTest extends TestCase
{
    use RefreshDatabase;

    private User $seoAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\AdminPermissionsSeeder::class);

        $this->seoAdmin = User::factory()->create(['role' => 'support']);
        $perm = \App\Models\Permission::where('name', 'seo.manage')->first();
        $this->seoAdmin->permissions()->attach($perm->id);
    }

    public function test_product_slug_change_creates_redirect(): void
    {
        $product = Product::factory()->create([
            'slug' => 'old-product-slug',
            'status' => ProductStatus::Active,
        ]);

        $product->update(['slug' => 'new-product-slug']);

        $this->assertDatabaseHas('slug_redirects', [
            'from_path' => '/products/old-product-slug',
            'to_path' => '/products/new-product-slug',
            'status_code' => 301,
        ]);
    }

    public function test_blog_post_slug_change_creates_redirect(): void
    {
        $post = BlogPost::factory()->create([
            'slug' => 'old-blog-slug',
            'status' => 'published',
        ]);

        $post->update(['slug' => 'new-blog-slug']);

        $this->assertDatabaseHas('slug_redirects', [
            'from_path' => '/blog/old-blog-slug',
            'to_path' => '/blog/new-blog-slug',
            'status_code' => 301,
        ]);
    }

    public function test_chain_collapse_flattens_multi_hop_redirects(): void
    {
        $service = app(RedirectService::class);

        // A -> B
        $service->record('/products/step-a', '/products/step-b');

        // B -> C
        $service->record('/products/step-b', '/products/step-c');

        // Both A and B should now point directly to C
        $this->assertDatabaseHas('slug_redirects', [
            'from_path' => '/products/step-a',
            'to_path' => '/products/step-c',
        ]);

        $this->assertDatabaseHas('slug_redirects', [
            'from_path' => '/products/step-b',
            'to_path' => '/products/step-c',
        ]);
    }

    public function test_loop_prevention_rejects_circular_redirects(): void
    {
        $service = app(RedirectService::class);

        // A -> B
        $service->record('/page-a', '/page-b');

        // Trying to record B -> A via admin validation should fail
        $this->expectException(ValidationException::class);
        $service->validateManualRedirect('/page-b', '/page-a');
    }

    public function test_open_redirect_is_rejected(): void
    {
        $service = app(RedirectService::class);

        $this->expectException(ValidationException::class);
        $service->validateManualRedirect('/local-path', 'https://evil.com');
    }

    public function test_revive_slug_deletes_old_redirect(): void
    {
        $service = app(RedirectService::class);

        $service->record('/products/special-item', '/products/newer-item');
        $this->assertDatabaseHas('slug_redirects', ['from_path' => '/products/special-item']);

        // Revive special-item
        $service->revive('/products/special-item');
        $this->assertDatabaseMissing('slug_redirects', ['from_path' => '/products/special-item']);
    }

    public function test_admin_redirect_crud_endpoints(): void
    {
        // 1. List
        $response = $this->actingAs($this->seoAdmin)
            ->getJson('/api/v1/admin/seo/redirects');

        $response->assertOk();

        // 2. Create valid redirect
        $createRes = $this->actingAs($this->seoAdmin)
            ->postJson('/api/v1/admin/seo/redirects', [
                'from_path' => '/old-landing',
                'to_path' => '/new-landing',
                'status_code' => 301,
            ]);

        $createRes->assertCreated();
        $id = $createRes->json('data.id');

        // 3. Delete redirect
        $delRes = $this->actingAs($this->seoAdmin)
            ->deleteJson("/api/v1/admin/seo/redirects/{$id}");

        $delRes->assertOk();
        $this->assertDatabaseMissing('slug_redirects', ['id' => $id]);
    }

    public function test_admin_redirect_requires_permission(): void
    {
        $unauthorizedUser = User::factory()->create();

        $this->actingAs($unauthorizedUser)
            ->getJson('/api/v1/admin/seo/redirects')
            ->assertForbidden();
    }
}
