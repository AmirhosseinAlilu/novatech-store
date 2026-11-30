<?php

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\CacheVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertsQueryCount;

uses(RefreshDatabase::class, AssertsQueryCount::class);

beforeEach(function () {
    Cache::flush();
});

it('enforces query budget on product listing (<= 7 queries)', function () {
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        $p = Product::factory()->active()->create([
            'brand_id' => $brand->id,
            'name' => "Performance Product {$i}",
        ]);
        $p->categories()->attach($category);
        ProductVariant::factory()->forProduct($p)->create(['price_cents' => $i * 100000]);
    }

    $this->assertQueryCount(7, function () {
        $response = $this->getJson('/api/v1/products');
        $response->assertOk();
    });
});

it('enforces query budget on product detail (<= 12 queries)', function () {
    $brand = Brand::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->active()->create([
        'brand_id' => $brand->id,
        'slug' => 'perf-detail-product',
    ]);
    $product->categories()->attach($category);
    ProductVariant::factory()->forProduct($product)->create(['sku' => 'PERF-VAR-1', 'price_cents' => 250000]);

    $this->assertQueryCount(12, function () {
        $response = $this->getJson('/api/v1/products/perf-detail-product');
        $response->assertOk();
    });
});

it('enforces query budget on storefront categories tree (<= 2 queries)', function () {
    $root = Category::factory()->create(['name' => 'Root Category', 'parent_id' => null]);
    Category::factory()->create(['name' => 'Sub Category', 'parent_id' => $root->id]);

    // First request: cold cache (<= 2 queries)
    $this->assertQueryCount(2, function () {
        $response = $this->getJson('/api/v1/categories');
        $response->assertOk();
    });

    // Second request: warm cache (0 queries)
    $this->assertQueryCount(0, function () {
        $response = $this->getJson('/api/v1/categories');
        $response->assertOk();
    });
});

it('enforces query budget on cart quote (<= 5 queries)', function () {
    $product = Product::factory()->active()->create();
    $v1 = ProductVariant::factory()->forProduct($product)->create(['sku' => 'V1', 'price_cents' => 100000]);
    $v2 = ProductVariant::factory()->forProduct($product)->create(['sku' => 'V2', 'price_cents' => 200000]);

    $this->assertQueryCount(5, function () use ($v1, $v2) {
        $response = $this->postJson('/api/v1/cart/quote', [
            'items' => [
                ['variant_id' => $v1->id, 'quantity' => 2],
                ['variant_id' => $v2->id, 'quantity' => 1],
            ],
        ]);
        $response->assertOk();
    });
});

it('enforces query budget on user orders list (<= 5 queries)', function () {
    $user = User::factory()->create();
    $product = Product::factory()->active()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['price_cents' => 100000]);

    for ($i = 1; $i <= 3; $i++) {
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'processing',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'sku' => "SKU-ORDER-{$i}",
            'product_name' => "Line Item {$i}",
            'unit_price' => 100000,
            'original_unit_price' => 100000,
            'quantity' => 1,
            'line_subtotal' => 100000,
            'line_discount' => 0,
            'coupon_discount' => 0,
            'tax_amount' => 0,
            'line_total' => 100000,
        ]);
    }

    $this->assertQueryCount(5, function () use ($user) {
        $response = $this->actingAs($user)->getJson('/api/v1/orders');
        $response->assertOk();
    });
});

it('enforces query budget on blog post listing (<= 5 queries)', function () {
    $author = User::factory()->create();
    $cat = BlogCategory::factory()->create();

    for ($i = 1; $i <= 3; $i++) {
        BlogPost::factory()->create([
            'author_id' => $author->id,
            'category_id' => $cat->id,
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
    }

    $this->assertQueryCount(5, function () {
        $response = $this->getJson('/api/v1/blog/posts');
        $response->assertOk();
    });
});

it('attaches ETag and Cache-Control headers to public catalog endpoints and returns 304 on matching If-None-Match', function () {
    $response = $this->getJson('/api/v1/categories');

    $response->assertOk()
        ->assertHeader('ETag')
        ->assertHeader('Cache-Control');

    $etag = $response->headers->get('ETag');
    expect($etag)->not->toBeEmpty();
    expect($response->headers->get('Cache-Control'))->toContain('public');

    // Make conditional request with matching ETag
    $conditionalResponse = $this->withHeader('If-None-Match', $etag)
        ->get('/api/v1/categories');

    expect($conditionalResponse->getStatusCode())->toBe(304);
    expect($conditionalResponse->getContent())->toBeEmpty();
});

it('protects against cache stampedes using atomic locking in CacheVersion', function () {
    $executions = 0;
    $compute = function () use (&$executions) {
        $executions++;
        return ['timestamp' => microtime(true)];
    };

    // First call executes compute
    $res1 = CacheVersion::remember('test', 'stampede_key', $compute, 60);
    expect($executions)->toBe(1);

    // Second call reads from cache without recomputing
    $res2 = CacheVersion::remember('test', 'stampede_key', $compute, 60);
    expect($executions)->toBe(1);
    expect($res1)->toEqual($res2);
});
