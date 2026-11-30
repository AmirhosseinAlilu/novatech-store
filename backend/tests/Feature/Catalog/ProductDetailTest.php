<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('product_images')->delete();
    DB::table('variant_attribute_values')->delete();
    DB::table('product_attribute_values')->delete();
    DB::table('product_variants')->delete();
    DB::table('category_product')->delete();
    DB::table('product_attribute')->delete();
    DB::table('attribute_values')->delete();
    DB::table('attributes')->delete();
    DB::table('products')->delete();
    DB::table('categories')->delete();
    DB::table('brands')->delete();
});

it('serves a published product with its full detail payload', function () {
    $product = Product::factory()->active()->create(['slug' => 'test-product']);
    ProductVariant::factory()->forProduct($product)->create(['sku' => 'SKU-1', 'price_cents' => 1000]);

    $this->getJson('/api/v1/products/test-product')
        ->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => [
                'id', 'name', 'slug', 'short_description', 'primary_image',
                'brand', 'category', 'price', 'rating', 'in_stock',
                'default_variant_id', 'sku', 'description', 'breadcrumbs',
                'images', 'variants', 'options', 'specifications',
                'rating_summary', 'seo', 'weight', 'dimensions', 'published_at',
            ],
            'errors',
        ]);
});

it('404s a draft product without leaking that the slug exists', function () {
    Product::factory()->draft()->create(['slug' => 'draft-product']);

    $this->getJson('/api/v1/products/draft-product')->assertNotFound();
});

it('404s an archived product', function () {
    Product::factory()->archived()->create(['slug' => 'archived-product']);

    $this->getJson('/api/v1/products/archived-product')->assertNotFound();
});

it('404s an unknown slug', function () {
    $this->getJson('/api/v1/products/no-such-product')->assertNotFound();
});

it('hides inactive variants from the detail page', function () {
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create(['sku' => 'ACTIVE']);
    ProductVariant::factory()->forProduct($product)->inactive()->create(['sku' => 'INACTIVE']);

    $response = $this->getJson("/api/v1/products/{$product->slug}");
    $skus = collect($response->json('data.variants'))->pluck('sku');

    expect($skus)->toContain('ACTIVE')->not->toContain('INACTIVE');
});

it('shows the variant\'s own price and discount', function () {
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create([
        'sku' => 'SKU-1',
        'price_cents' => 800,
        'compare_price_cents' => 1000,
    ]);

    $response = $this->getJson("/api/v1/products/{$product->slug}");
    $variant = collect($response->json('data.variants'))->first();

    expect($variant['price_cents'])->toBe(800)
        ->and($variant['compare_price_cents'])->toBe(1000)
        ->and($variant['discount_percent'])->toBe(20);
});

it('caps the availability hint and never exposes the real count', function () {
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create();

    $response = $this->getJson("/api/v1/products/{$product->slug}");
    $variant = collect($response->json('data.variants'))->first();

    expect($variant['available_quantity'])->toBeLessThanOrEqual(10);
});

it('exposes no internal fields', function () {
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create();

    $response = $this->getJson("/api/v1/products/{$product->slug}");
    $json = json_encode($response->json('data'));

    expect($json)->not->toContain('deleted_at')
        ->and($json)->not->toContain('cost_price')
        ->and($json)->not->toContain('reserved_stock')
        ->and($json)->not->toContain('internal_notes');
});

it('serves the variant selector\'s axes and values', function () {
    $color = Attribute::factory()->variant()->create(['slug' => 'color']);
    $size = Attribute::factory()->variant()->create(['slug' => 'size']);

    $red = AttributeValue::factory()->forAttribute($color)->create(['slug' => 'red']);
    $blue = AttributeValue::factory()->forAttribute($color)->create(['slug' => 'blue']);
    $small = AttributeValue::factory()->forAttribute($size)->create(['slug' => 's']);

    $product = Product::factory()->active()->create();
    $product->attributes()->attach([$color->id, $size->id]);

    $variant = ProductVariant::factory()->forProduct($product)->create();
    $variant->attributeValues()->attach([$red->id, $small->id]);

    $response = $this->getJson("/api/v1/products/{$product->slug}");
    $options = collect($response->json('data.options'));

    $colorOption = $options->firstWhere('slug', 'color');
    expect($colorOption['name'])->toBe($color->name);
    expect(collect($colorOption['values'])->pluck('slug'))->toContain('red');
});

it('serves related products in the same category excluding itself', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->active()->create();
    $product->categories()->attach($category->id);

    $sibling1 = Product::factory()->active()->create();
    $sibling1->categories()->attach($category->id);
    $sibling2 = Product::factory()->active()->create();
    $sibling2->categories()->attach($category->id);

    $other = Product::factory()->active()->create();

    $response = $this->getJson("/api/v1/products/{$product->slug}/related");
    $ids = collect($response->json('data'))->pluck('id');

    expect($ids)->toContain($sibling1->id, $sibling2->id)
        ->not->toContain($product->id)
        ->not->toContain($other->id);
});

it('caps related products at 12', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->active()->create();
    $product->categories()->attach($category->id);

    for ($i = 0; $i < 15; $i++) {
        $p = Product::factory()->active()->create();
        $p->categories()->attach($category->id);
    }

    $response = $this->getJson("/api/v1/products/{$product->slug}/related");
    expect($response->json('data'))->toHaveCount(12);
});
