<?php

namespace Tests\Feature\Seo;

use App\Enums\ProductStatus;
use App\Http\Resources\ProductDetailResource;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Services\Seo\SeoMetaResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class SeoMetaResolverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Force indexing enabled in test so canonical test vectors match production expectations
        config()->set('seo.indexing_enabled', true);
    }

    public function test_shared_canonical_test_vectors(): void
    {
        // Seed entities needed by test vectors
        $category = Category::factory()->create([
            'name' => 'کالای دیجیتال',
            'slug' => 'کالای-دیجیتال',
            'is_active' => true,
        ]);

        $product = Product::factory()->create([
            'name' => 'گوشی موبایل سامسونگ',
            'slug' => 'گوشی-موبایل-سامسونگ',
            'status' => ProductStatus::Active,
        ]);
        $product->categories()->attach($category->id);

        $blogCategory = BlogCategory::factory()->create([
            'name' => 'تکنولوژی',
            'slug' => 'تکنولوژی',
        ]);

        BlogPost::factory()->create([
            'title' => 'راهنمای خرید گوشی',
            'slug' => 'راهنمای-خرید-گوشی',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'category_id' => $blogCategory->id,
        ]);

        $vectorsPath = base_path('../docs/seo/canonical-test-vectors.json');
        $this->assertFileExists($vectorsPath);

        $vectors = json_decode(file_get_contents($vectorsPath), true);
        $this->assertIsArray($vectors);

        $resolver = app(SeoMetaResolver::class);

        foreach ($vectors as $vector) {
            $input = $vector['input'];
            $parsedUrl = parse_url($input);
            $path = $parsedUrl['path'] ?? '/';
            $query = [];
            if (isset($parsedUrl['query'])) {
                parse_str($parsedUrl['query'], $query);
            }

            $result = $resolver->forPath($path, $query);

            $this->assertTrue($result->isOk(), "Failed asserting vector isOk: {$vector['description']} ({$input})");
            $this->assertNotNull($result->seo, "Missing SEO metadata for {$input}");

            $this->assertEquals(
                $vector['expected_canonical'],
                $result->seo->canonical,
                "Canonical mismatch for {$vector['description']} ({$input})"
            );

            $this->assertEquals(
                $vector['expected_robots'],
                $result->seo->robots,
                "Robots mismatch for {$vector['description']} ({$input})"
            );
        }
    }

    public function test_xss_injection_in_title_and_description_is_escaped(): void
    {
        $maliciousTitle = '</script><script>alert("XSS")</script>';
        $post = BlogPost::factory()->create([
            'title' => $maliciousTitle,
            'slug' => 'xss-safe-slug',
            'status' => 'published',
            'published_at' => now()->subHour(),
        ]);

        $resolver = app(SeoMetaResolver::class);
        $result = $resolver->forPath("/blog/{$post->slug}");

        $this->assertTrue($result->isOk());

        // Snapshot escaping
        $this->assertStringNotContainsString('<script>alert("XSS")</script>', $result->snapshot);
        $this->assertStringContainsString('&lt;/script&gt;&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;', $result->snapshot);

        // JSON-LD escaping
        $json = json_encode($result->seo->jsonLd, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringContainsString('\u003C\/script\u003E', $json);
    }

    public function test_product_detail_resource_backward_compatibility(): void
    {
        $product = Product::factory()->create([
            'name' => 'Xiaomi Redmi Note 13',
            'slug' => 'xiaomi-note-13',
            'status' => ProductStatus::Active,
            'min_price_cents' => 27900,
            'max_price_cents' => 34900,
        ]);

        $resource = new ProductDetailResource($product);
        $payload = $resource->toArray(Request::create('/api/v1/products/xiaomi-note-13'));

        $this->assertArrayHasKey('seo', $payload);
        $seo = $payload['seo'];

        // Backward-compatible keys
        $this->assertArrayHasKey('meta_title', $seo);
        $this->assertArrayHasKey('meta_description', $seo);
        $this->assertArrayHasKey('canonical_url', $seo);
        $this->assertArrayHasKey('og_image', $seo);

        // Authoritative new keys
        $this->assertArrayHasKey('title', $seo);
        $this->assertArrayHasKey('description', $seo);
        $this->assertArrayHasKey('canonical', $seo);
        $this->assertArrayHasKey('robots', $seo);
        $this->assertArrayHasKey('og', $seo);
        $this->assertArrayHasKey('twitter', $seo);
        $this->assertArrayHasKey('breadcrumbs', $seo);
        $this->assertArrayHasKey('json_ld', $seo);
    }
}
