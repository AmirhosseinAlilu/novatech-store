<?php

namespace Tests\Feature\Seo;

use App\Enums\ProductStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SitemapAndFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_index_returns_xml_with_sub_sitemaps(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=utf-8');

        $content = $response->getContent();
        $this->assertStringContainsString('<sitemapindex', $content);
        $this->assertStringContainsString('/sitemaps/products-1.xml', $content);
        $this->assertStringContainsString('/sitemaps/categories.xml', $content);
        $this->assertStringContainsString('/sitemaps/blog.xml', $content);
        $this->assertStringContainsString('/sitemaps/pages.xml', $content);
    }

    public function test_products_sitemap_contains_published_products(): void
    {
        Product::factory()->create([
            'slug' => 'گوشی-سامسونگ-s24',
            'status' => ProductStatus::Active,
        ]);
        Product::factory()->create([
            'slug' => 'draft-product',
            'status' => 'draft',
        ]);

        $response = $this->get('/sitemaps/products-1.xml');

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('<urlset', $content);
        $this->assertStringContainsString(rawurlencode('گوشی-سامسونگ-s24'), $content);
        $this->assertStringNotContainsString('draft-product', $content);
    }

    public function test_categories_sitemap_contains_active_categories(): void
    {
        Category::factory()->create([
            'slug' => 'موبایل-و-تبلت',
            'is_active' => true,
        ]);
        Category::factory()->create([
            'slug' => 'inactive-category',
            'is_active' => false,
        ]);

        $response = $this->get('/sitemaps/categories.xml');

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString(rawurlencode('موبایل-و-تبلت'), $content);
        $this->assertStringNotContainsString('inactive-category', $content);
    }

    public function test_blog_sitemap_contains_posts_categories_and_tags_with_min_posts(): void
    {
        config()->set('seo.tag_index_min_posts', 2);

        $cat = BlogCategory::factory()->create(['slug' => 'بررسی-فناوری']);
        $tagQualifying = BlogTag::factory()->create(['slug' => 'هوش-مصنوعی']);
        $tagUnderLimit = BlogTag::factory()->create(['slug' => 'اخبار-کوتاه']);

        // Create 2 published posts for tagQualifying
        $p1 = BlogPost::factory()->create([
            'slug' => 'مقاله-اول',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'category_id' => $cat->id,
        ]);
        $p1->tags()->attach($tagQualifying->id);

        $p2 = BlogPost::factory()->create([
            'slug' => 'مقاله-دوم',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'category_id' => $cat->id,
        ]);
        $p2->tags()->attach($tagQualifying->id);
        $p2->tags()->attach($tagUnderLimit->id); // only 1 post for under limit tag

        $response = $this->get('/sitemaps/blog.xml');

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('/blog', $content);
        $this->assertStringContainsString(rawurlencode('مقاله-اول'), $content);
        $this->assertStringContainsString(rawurlencode('بررسی-فناوری'), $content);
        $this->assertStringContainsString(rawurlencode('هوش-مصنوعی'), $content);
        $this->assertStringNotContainsString(rawurlencode('اخبار-کوتاه'), $content);
    }

    public function test_robots_txt_when_indexing_enabled_and_disabled(): void
    {
        // 1. Indexing disabled (non-production default)
        config()->set('seo.indexing_enabled', false);
        $resDev = $this->get('/robots.txt');
        $resDev->assertOk();
        $this->assertEquals("User-agent: *\nDisallow: /\n", $resDev->getContent());

        // 2. Indexing enabled (production)
        config()->set('seo.indexing_enabled', true);
        $resProd = $this->get('/robots.txt');
        $resProd->assertOk();
        $contentProd = $resProd->getContent();
        $this->assertStringContainsString('Disallow: /admin/', $contentProd);
        $this->assertStringContainsString('Disallow: /cart', $contentProd);
        $this->assertStringContainsString('Sitemap:', $contentProd);
    }

    public function test_rss_feed_emits_valid_rss_xml(): void
    {
        $post = BlogPost::factory()->create([
            'title' => 'عنوان پست وبلاگ تست',
            'slug' => 'post-rss-test',
            'excerpt' => 'توضیحات خلاصه برای فید',
            'status' => 'published',
            'published_at' => now()->subHour(),
        ]);

        $response = $this->get('/blog/feed.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/rss+xml; charset=utf-8');

        $content = $response->getContent();
        $this->assertStringContainsString('<rss version="2.0"', $content);
        $this->assertStringContainsString('<title>عنوان پست وبلاگ تست</title>', $content);
        $this->assertStringContainsString('توضیحات خلاصه برای فید', $content);
    }
}
