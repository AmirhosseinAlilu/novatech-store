<?php

namespace Tests\Feature\Seo;

use App\Enums\ProductStatus;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SeoAuditCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('seo.shell.enabled', true);
        config()->set('seo.indexing_enabled', true);
    }

    public function test_seo_audit_command_runs_successfully_and_reports_healthy_urls(): void
    {
        Product::factory()->create([
            'name' => 'Xiaomi Redmi Note 13',
            'slug' => 'xiaomi-note-13',
            'status' => ProductStatus::Active,
            'description' => 'Full product overview and technical specifications for the Xiaomi Redmi Note 13 smartphone tested in SEO audit.',
        ]);

        Category::factory()->create([
            'name' => 'Mobile & Tablets',
            'slug' => 'mobile-tablet',
            'description' => 'Shop smartphones and tablets online with fast shipping and verified hardware warranty at NovaTech Store.',
        ]);

        BlogPost::factory()->published()->create([
            'title' => 'Xiaomi Redmi Note 13 In-Depth Review',
            'slug' => 'xiaomi-note-13-review',
            'excerpt' => 'In this article we review the performance, camera quality, and battery life of the Xiaomi Redmi Note 13.',
        ]);

        $this->artisan('seo:audit', ['--limit' => 50])
            ->expectsOutputToContain('SEO Audit Summary')
            ->assertExitCode(0);
    }

    public function test_seo_audit_command_can_filter_by_type(): void
    {
        Product::factory()->create([
            'name' => 'Samsung Galaxy Tab S9',
            'slug' => 'samsung-tab-s9',
            'status' => ProductStatus::Active,
        ]);

        $this->artisan('seo:audit', ['--type' => 'products', '--limit' => 10])
            ->expectsOutputToContain('/products/samsung-tab-s9')
            ->assertExitCode(0);
    }
}
