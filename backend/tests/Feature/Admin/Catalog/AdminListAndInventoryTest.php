<?php

use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin catalog listing + inventory (Phase 12 — M2)
|--------------------------------------------------------------------------
|
| The management listing surfaces every lifecycle state and the stock
| aggregates a product manager scans a table for. Inventory adjustments go
| through the ledger so the before/after is auditable — a bare column update
| would leave the number moved and nobody accountable.
*/

beforeEach(function () {
    $this->signInAsAdmin();
});

it('lists products across every status for an admin', function () {
    Product::factory()->create(['status' => ProductStatus::Draft]);
    Product::factory()->create(['status' => ProductStatus::Active]);

    $this->spa()->getJson('/api/v1/admin/products')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'status', 'variants_count', 'total_stock']]]);
});

// A dedicated customer-403 case lives in RouteGuardTest, which exercises
// every admin GET route — including this one — through the session guard.
it('filters the admin product list by status', function () {
    Product::factory()->create(['status' => ProductStatus::Draft]);
    Product::factory()->create(['status' => ProductStatus::Active]);

    $this->spa()->getJson('/api/v1/admin/products?status=draft')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('shows a product with all management relations', function () {
    $product = Product::factory()->has(ProductVariant::factory()->state(['sku' => 'SKU-1']), 'variants')->create([
        'status' => ProductStatus::Active,
    ]);

    $this->spa()->getJson("/api/v1/admin/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $product->id)
        ->assertJsonStructure(['data' => ['variants', 'images', 'categories']]);
});

it('lists brands for the admin', function () {
    Brand::factory()->count(2)->create();

    $this->spa()->getJson('/api/v1/admin/brands')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('lists categories for the admin', function () {
    Category::factory()->count(3)->create();

    $this->spa()->getJson('/api/v1/admin/categories')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('lists attributes with values for the admin', function () {
    $attribute = \App\Models\Attribute::factory()->create();
    \App\Models\AttributeValue::factory()->count(2)->create(['attribute_id' => $attribute->id]);

    $this->spa()->getJson('/api/v1/admin/attributes')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name']]]);
});

it('publishes a draft product and stamps published_at', function () {
    $product = Product::factory()->create(['status' => ProductStatus::Draft, 'published_at' => null]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    expect($product->fresh()->published_at)->not->toBeNull();
    expect(AuditLog::where('action', 'products.published')->exists())->toBeTrue();
});

it('unpublishes an active product back to draft', function () {
    $product = Product::factory()->create(['status' => ProductStatus::Active]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/unpublish")
        ->assertOk()
        ->assertJsonPath('data.status', 'draft');
});

it('adjusts a variant stock and writes a ledger row', function () {
    $variant = ProductVariant::factory()->create(['stock' => 10, 'reserved' => 2]);

    $this->spa()->patchJson("/api/v1/admin/variants/{$variant->id}/stock", ['quantity' => 5])
        ->assertOk()
        ->assertJsonPath('data.stock', 15);

    expect(InventoryTransaction::where('variant_id', $variant->id)
        ->where('type', 'adjustment')
        ->where('stock_before', 10)
        ->where('stock_after', 15)
        ->exists())->toBeTrue();

    expect(AuditLog::where('action', 'inventory.adjusted')->exists())->toBeTrue();
});

it('rejects a zero stock adjustment', function () {
    $variant = ProductVariant::factory()->create(['stock' => 10]);

    $this->spa()->patchJson("/api/v1/admin/variants/{$variant->id}/stock", ['quantity' => 0])
        ->assertStatus(422);
});
