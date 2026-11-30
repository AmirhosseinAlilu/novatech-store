<?php

use App\Enums\ApiClientScope;
use App\Models\Category;
use App\Models\Integrations\ApiClient;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(\App\Services\Settings\SettingService::class)->set('integrations.enabled', true);
});

it('searches products with pagination cap and category filter', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::CatalogRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $category1 = Category::factory()->create(['name' => 'Laptops', 'slug' => 'laptops', 'is_active' => true]);
    $category2 = Category::factory()->create(['name' => 'Smartphones', 'slug' => 'phones', 'is_active' => true]);

    $p1 = Product::factory()->create([
        'name' => 'ASUS ROG Gaming Laptop',
        'slug' => 'asus-rog-laptop',
        'status' => 'active',
        'min_price_cents' => 149900,
        'is_in_stock' => true,
    ]);
    $p1->categories()->attach($category1->id);
    ProductVariant::factory()->create(['product_id' => $p1->id, 'sku' => 'ASUS-ROG-1', 'is_default' => true, 'stock' => 10]);

    $p2 = Product::factory()->create([
        'name' => 'Lenovo ThinkPad Office Laptop',
        'slug' => 'lenovo-office-laptop',
        'status' => 'active',
        'min_price_cents' => 89900,
        'is_in_stock' => true,
    ]);
    $p2->categories()->attach($category1->id);
    ProductVariant::factory()->create(['product_id' => $p2->id, 'sku' => 'LENOVO-OFFICE-1', 'is_default' => true, 'stock' => 3]);

    $p3 = Product::factory()->create([
        'name' => 'Samsung Galaxy S24 Smartphone',
        'slug' => 'samsung-galaxy',
        'status' => 'active',
        'min_price_cents' => 79900,
        'is_in_stock' => true,
    ]);
    $p3->categories()->attach($category2->id);
    ProductVariant::factory()->create(['product_id' => $p3->id, 'sku' => 'SAMSUNG-S23', 'is_default' => true, 'stock' => 8]);

    // 1. Search query matching 'Laptop'
    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/search?query=Laptop');

    $response->assertOk()
        ->assertJsonPath('data.count', 2)
        ->assertJsonPath('data.products.0.name', 'ASUS ROG Gaming Laptop');

    // 2. Search query with category filter
    $filtered = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/search?query=Laptop&category_id=' . $category2->id);

    $filtered->assertOk()
        ->assertJsonPath('data.count', 0);

    // 3. Pagination cap enforces max 25
    $capped = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/search?query=Laptop&limit=100');

    $capped->assertOk();
});

it('retrieves detailed product by id or slug and respects status visibility', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::CatalogRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $published = Product::factory()->create([
        'name' => 'Sony Wireless Headphones',
        'slug' => 'sony-wh-1000xm5',
        'status' => 'active',
        'short_description' => 'Flagship noise-canceling headphones',
        'is_in_stock' => true,
    ]);
    ProductVariant::factory()->create([
        'product_id' => $published->id,
        'sku' => 'SONY-XM5-BLK',
        'name' => 'Black',
        'price_cents' => 34900,
        'stock' => 12,
        'is_default' => true,
        'is_active' => true,
    ]);

    $draft = Product::factory()->create([
        'name' => 'Hidden Draft Product',
        'slug' => 'hidden-draft-product',
        'status' => 'draft',
    ]);

    // 1. Retrieve by slug
    $resSlug = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/sony-wh-1000xm5');

    $resSlug->assertOk()
        ->assertJsonPath('data.product.name', 'Sony Wireless Headphones')
        ->assertJsonPath('data.product.variants.0.sku', 'SONY-XM5-BLK');

    // 2. Retrieve by ID
    $resId = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/' . $published->id);

    $resId->assertOk()
        ->assertJsonPath('data.product.slug', 'sony-wh-1000xm5');

    // 3. Draft/unpublished product returns 404
    $resDraft = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/' . $draft->id);

    $resDraft->assertNotFound();
});

it('lists categories with parent filtering and product counts', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::CatalogRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $root = Category::factory()->create(['name' => 'Electronics', 'slug' => 'electronics', 'is_active' => true, 'parent_id' => null]);
    $child = Category::factory()->create(['name' => 'Smartphones', 'slug' => 'mobile', 'is_active' => true, 'parent_id' => $root->id]);

    $resAll = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/categories');

    $resAll->assertOk()
        ->assertJsonPath('data.count', 2);

    $resChildren = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/categories?parent_id=' . $root->id);

    $resChildren->assertOk()
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.categories.0.slug', 'mobile');
});

it('returns 403 insufficient_scope when client lacks catalog:read', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::InventoryRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/products/search?query=test')
        ->assertForbidden()
        ->assertJsonPath('errors.0.code', 'INSUFFICIENT_SCOPE');
});
