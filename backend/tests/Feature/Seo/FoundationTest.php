<?php

use App\DTOs\SeoData;
use App\Services\ImageProcessor;
use App\Support\Admin\AdminPermissions;
use App\Support\Seo\CurrencyForSchema;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('seo config loads correct defaults', function (): void {
    expect(config('seo.indexing_enabled'))->toBeFalse()
        ->and(config('seo.shell.enabled'))->toBeFalse()
        ->and(config('seo.shell.dist_path'))->toBe(base_path('../frontend/dist/index.html'))
        ->and(config('seo.title_separator'))->toBe(' | ')
        ->and(config('seo.tag_index_min_posts'))->toBe(5)
        ->and(config('seo.sitemap.chunk_size'))->toBe(10000)
        ->and(config('seo.cache_ttl'))->toBe(3600);
});

test('currency for schema helper always emits USD and formatted decimal dollars', function (): void {
    expect(CurrencyForSchema::currency())->toBe('USD');
    // Project stores integer USD cents (ADR-005). 1500 cents formats as "15.00".
    expect(CurrencyForSchema::format(1_500))->toBe('15.00');
    // Helper handles converting from float dollars to integer cents
    expect(CurrencyForSchema::dollarsToCents(15.50))->toBe(1_550);
});

test('admin permissions include blog, comments, and seo capabilities', function (): void {
    expect(AdminPermissions::ALL)
        ->toContain('blog.manage')
        ->toContain('comments.moderate')
        ->toContain('seo.manage');

    $roles = AdminPermissions::roles();

    // Admin has ALL
    expect($roles['admin']['permissions'])->toContain('blog.manage', 'comments.moderate', 'seo.manage');
    // Manager has ALL
    expect($roles['manager']['permissions'])->toContain('blog.manage', 'comments.moderate', 'seo.manage');
    // Content manager has all three
    expect($roles['content_manager']['permissions'])->toContain('blog.manage', 'comments.moderate', 'seo.manage');
    // Others have none
    expect($roles['product_manager']['permissions'])->not->toContain('blog.manage', 'comments.moderate', 'seo.manage');
    expect($roles['order_manager']['permissions'])->not->toContain('blog.manage', 'comments.moderate', 'seo.manage');

    // Seeder seeds them idempotently
    $this->seed(AdminPermissionsSeeder::class);
    expect(\App\Models\Permission::whereIn('name', ['blog.manage', 'comments.moderate', 'seo.manage'])->count())->toBe(3);
});

test('seo data dto formats properly with en_US locale and absolute urls', function (): void {
    $seo = new SeoData(
        title: 'Sample Page Title',
        description: 'Sample SEO meta description',
        canonical: 'http://localhost:5173/test-page',
        robots: 'index,follow',
        ogType: 'article',
        ogImage: 'http://localhost:5173/storage/images/sample.webp',
        ogTitle: 'Sample OpenGraph Title',
        ogDescription: 'Sample OpenGraph Description',
        twitterCard: 'summary_large_image',
        twitterImage: 'http://localhost:5173/storage/images/sample.webp',
        breadcrumbs: [
            ['name' => 'Home', 'url' => 'http://localhost:5173/'],
            ['name' => 'Blog', 'url' => 'http://localhost:5173/blog'],
        ],
        jsonLd: [
            ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => 'Sample Page Title'],
        ],
    );

    $array = $seo->toArray();

    expect($array['title'])->toBe('Sample Page Title')
        ->and($array['description'])->toBe('Sample SEO meta description')
        ->and($array['canonical'])->toBe('http://localhost:5173/test-page')
        ->and($array['robots'])->toBe('index,follow')
        ->and($array['og']['locale'])->toBe('en_US')
        ->and($array['og']['type'])->toBe('article')
        ->and($array['og']['image'])->toBe('http://localhost:5173/storage/images/sample.webp')
        ->and($array['twitter']['card'])->toBe('summary_large_image')
        ->and($array['breadcrumbs'])->toHaveCount(2)
        ->and($array['json_ld'])->toHaveCount(1);
});

test('image processor blog profile processes and generates medium and thumb variants', function (): void {
    Storage::fake('public');

    // Create an image (1200x800)
    $image = UploadedFile::fake()->image('test-post.jpg', 1200, 800);

    $processor = app(ImageProcessor::class);
    $result = $processor->process($image, 'blog');

    expect($result)->toHaveKeys(['path', 'medium_path', 'thumb_path', 'width', 'height', 'mime'])
        ->and($result['width'])->toBe(1200)
        ->and($result['height'])->toBe(800)
        ->and($result['path'])->toEndWith('.webp')
        ->and($result['medium_path'])->toEndWith('.webp')
        ->and($result['thumb_path'])->toEndWith('.webp');

    Storage::disk('public')->assertExists($result['path']);
    Storage::disk('public')->assertExists($result['medium_path']);
    Storage::disk('public')->assertExists($result['thumb_path']);
});

test('image processor blog profile rejects file exceeding 3MB', function (): void {
    Storage::fake('public');

    // 3.5 MB file
    $image = UploadedFile::fake()->create('large-file.jpg', 3500, 'image/jpeg');

    $processor = app(ImageProcessor::class);
    expect(fn () => $processor->process($image, 'blog'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});
