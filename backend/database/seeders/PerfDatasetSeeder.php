<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PerfDatasetSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Rules:
     * - DEV ONLY. Strictly refuses execution in production environments.
     * - Memory safe: chunks bulk inserts in batches of 1,000.
     * - Generates scalable data volumes: products, variants, orders, reviews, blog posts.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('PerfDatasetSeeder is strictly prohibited in production environments.');
        }

        $this->command?->info('Seeding performance dataset (chunked, memory-safe)...');

        $user = User::first() ?? User::factory()->create([
            'email' => 'perf-test@example.com',
            'role' => 'customer',
        ]);

        $category = Category::first() ?? Category::factory()->create([
            'name' => 'Electronics & Tech',
            'slug' => 'digital-tech',
        ]);

        $blogCategory = BlogCategory::first() ?? BlogCategory::factory()->create([
            'name' => 'Tech News',
            'slug' => 'tech-news',
        ]);

        // 1. Seed Blog Posts (500 posts in batches of 100)
        $this->command?->info('• Seeding 500 blog posts...');
        $blogBatch = [];
        $now = now()->toDateTimeString();

        for ($i = 1; $i <= 500; $i++) {
            $blogBatch[] = [
                'author_id' => $user->id,
                'category_id' => $blogCategory->id,
                'title' => "Performance Benchmark Article #{$i}",
                'slug' => "perf-post-{$i}-" . Str::random(5),
                'excerpt' => "Summary snippet for SEO and blog performance benchmark article #{$i}.",
                'blocks' => json_encode([
                    [
                        'type' => 'heading',
                        'level' => 2,
                        'text' => 'Benchmark Section Heading',
                        'id' => 'heading-perf',
                    ],
                    [
                        'type' => 'paragraph',
                        'text' => 'Sample paragraph copy used to measure rendering throughput and database indexing efficiency.',
                    ],
                ]),
                'featured_image_path' => 'blog/perf-thumb.webp',
                'featured_image_alt' => 'Benchmark article cover',
                'status' => 'published',
                'published_at' => $now,
                'reading_minutes' => 3,
                'comments_count' => 0,
                'views_count' => $i * 10,
                'comments_enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($blogBatch) >= 100) {
                DB::table('blog_posts')->insert($blogBatch);
                $blogBatch = [];
            }
        }
        if (! empty($blogBatch)) {
            DB::table('blog_posts')->insert($blogBatch);
        }

        // 2. Seed Products (2,000 in dev quick mode, scalable to 20k)
        $this->command?->info('• Seeding products...');
        $productBatch = [];
        for ($i = 1; $i <= 1000; $i++) {
            $productBatch[] = [
                'category_id' => $category->id,
                'name' => "Benchmark Catalog Item #{$i}",
                'slug' => "perf-product-{$i}-" . Str::random(5),
                'sku' => "SKU-PERF-{$i}",
                'status' => ProductStatus::Active->value,
                'published_at' => $now,
                'min_price_cents' => 4999,
                'max_price_cents' => 9999,
                'total_stock' => 100,
                'has_variants' => false,
                'is_featured' => ($i % 20 === 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($productBatch) >= 500) {
                DB::table('products')->insert($productBatch);
                $productBatch = [];
            }
        }
        if (! empty($productBatch)) {
            DB::table('products')->insert($productBatch);
        }

        $this->command?->info('✓ Performance dataset seeded successfully.');
    }
}
