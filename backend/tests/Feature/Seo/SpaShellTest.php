<?php

namespace Tests\Feature\Seo;

use App\Enums\ProductStatus;
use App\Models\BlogPost;
use App\Models\Product;
use App\Models\SlugRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SpaShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('seo.shell.enabled', true);
        config()->set('seo.indexing_enabled', true);
    }

    public function test_spa_shell_serves_home_page_with_injected_head_and_root_snapshot(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));

        $html = $response->getContent();

        // Marker replaced and data-seo-ssr attributes present
        $this->assertStringContainsString('data-seo-ssr="1"', $html);
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost:5173/" data-seo-ssr="1" />', $html);
        $this->assertStringContainsString('<meta name="robots" content="index,follow" data-seo-ssr="1" />', $html);
        $this->assertStringContainsString('<meta property="og:type" content="website"', $html);
        $this->assertStringContainsString('application/ld+json', $html);

        // Root snapshot present inside #root
        $this->assertStringContainsString('<div id="root">', $html);
        $this->assertStringContainsString('<h1>', $html);
    }

    public function test_spa_shell_serves_product_detail_with_json_ld_and_price_snapshot(): void
    {
        $product = Product::factory()->create([
            'name' => 'ASUS ROG Gaming Laptop',
            'slug' => 'asus-rog-laptop',
            'status' => ProductStatus::Active,
            'min_price_cents' => 95000,
        ]);

        $response = $this->get('/products/asus-rog-laptop');

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<title>ASUS ROG Gaming Laptop | ' . config('app.name') . '</title>', $html);
        $this->assertStringContainsString('http://localhost:5173/products/asus-rog-laptop', $html);
        $this->assertStringContainsString('$950.00', $html);
        $this->assertStringContainsString('ASUS ROG Gaming Laptop', $html);
    }

    public function test_spa_shell_serves_blog_post_detail(): void
    {
        $post = BlogPost::factory()->create([
            'title' => 'Sample Tech Article',
            'slug' => 'test-blog-post',
            'meta_title' => null,
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $response = $this->get('/blog/test-blog-post');

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<title>Sample Tech Article | ' . config('app.name') . ' Blog</title>', $html);
        $this->assertStringContainsString('data-seo-ssr="1"', $html);
        $this->assertStringContainsString('http://localhost:5173/blog/test-blog-post', $html);
    }

    public function test_spa_shell_redirects_for_301_slug_redirect(): void
    {
        SlugRedirect::create([
            'from_path' => '/products/old-slug',
            'to_path' => '/products/new-slug',
            'status_code' => 301,
        ]);

        $response = $this->get('/products/old-slug');

        $response->assertRedirect('/products/new-slug');
        $response->assertStatus(301);
    }

    public function test_spa_shell_returns_404_status_for_missing_content(): void
    {
        $response = $this->get('/products/non-existent-product-slug');

        $response->assertStatus(404);
        $html = $response->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow" data-seo-ssr="1" />', $html);
        $this->assertStringContainsString('Page Not Found', $html);
    }

    public function test_spa_shell_aborts_404_when_disabled(): void
    {
        config()->set('seo.shell.enabled', false);

        $response = $this->get('/');
        $response->assertNotFound();
    }
}
