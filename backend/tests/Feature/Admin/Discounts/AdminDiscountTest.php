<?php

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->signInAsAdmin();
});

it('lists discounts for an admin', function () {
    Discount::factory()->count(3)->create();

    $this->spa()->getJson('/api/v1/admin/discounts')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'code', 'type', 'value', 'is_active', 'is_expired', 'remaining_uses']]]);
});

it('creates a discount with an auto-generated code', function () {
    $response = $this->spa()->postJson('/api/v1/admin/discounts', [
        'type' => 'percentage',
        'value' => 15,
        'applicable_items' => [
            ['type' => 'product', 'id' => Product::factory()->create()->id],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['id', 'code', 'type', 'value']]);

    $code = $response->json('data.code');
    expect($code)->toStartWith('DISCOUNT-');
    expect(AuditLog::where('action', 'discounts.created')->exists())->toBeTrue();
});

it('creates a discount with an explicit code', function () {
    $this->spa()->postJson('/api/v1/admin/discounts', [
        'code' => 'SUMMER25',
        'type' => 'fixed',
        'value' => 500000,
        'applicable_items' => [
            ['type' => 'category', 'id' => Category::factory()->create()->id],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.code', 'SUMMER25')
        ->assertJsonPath('data.type', 'fixed');
});

it('creates a storewide discount with no applicable items', function () {
    $this->spa()->postJson('/api/v1/admin/discounts', [
        'type' => 'percentage',
        'value' => 10,
    ])->assertCreated()
        ->assertJsonPath('data.applicable_items', []);
});

it('rejects an unknown applicable type', function () {
    $this->spa()->postJson('/api/v1/admin/discounts', [
        'type' => 'percentage',
        'value' => 10,
        'applicable_items' => [['type' => 'bogus', 'id' => 1]],
    ])->assertStatus(422);
});

it('shows a discount with its items resolved to labels', function () {
    $product = Product::factory()->create(['name' => 'Galaxy S24']);
    $discount = Discount::factory()->create();
    $discount->items()->create(['applicable_type' => Product::class, 'applicable_id' => $product->id]);

    $this->spa()->getJson("/api/v1/admin/discounts/{$discount->id}")
        ->assertOk()
        ->assertJsonPath('data.applicable_items.0.label', 'Galaxy S24');
});

it('updates a discount', function () {
    $discount = Discount::factory()->create(['value' => 10, 'type' => 'percentage']);

    $this->spa()->patchJson("/api/v1/admin/discounts/{$discount->id}", ['value' => 25])
        ->assertOk()
        ->assertJsonPath('data.value', 25);

    expect($discount->fresh()->value)->toBe(25);
    expect(AuditLog::where('action', 'discounts.updated')->exists())->toBeTrue();
});

it('deactivates a discount without deleting it', function () {
    $discount = Discount::factory()->create(['is_active' => true]);

    $this->spa()->deleteJson("/api/v1/admin/discounts/{$discount->id}")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($discount->fresh()->is_active)->toBeFalse();
    expect(AuditLog::where('action', 'discounts.deactivated')->exists())->toBeTrue();
});

it('filters discounts by type', function () {
    Discount::factory()->create(['type' => 'percentage']);
    Discount::factory()->create(['type' => 'fixed']);

    $this->spa()->getJson('/api/v1/admin/discounts?type=percentage')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});
