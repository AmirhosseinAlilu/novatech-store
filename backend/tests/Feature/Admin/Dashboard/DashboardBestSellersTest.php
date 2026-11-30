<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns best sellers by quantity from paid orders in range', function (): void {
    $productA = Product::factory()->active()->create(['name' => 'A']);
    $productB = Product::factory()->active()->create(['name' => 'B']);
    $variantA = \App\Models\ProductVariant::factory()->forProduct($productA)->create(['price_cents' => 100_000, 'stock' => 10]);
    $variantB = \App\Models\ProductVariant::factory()->forProduct($productB)->create(['price_cents' => 50_000, 'stock' => 10]);

    $paid = Order::factory()->create([
        'status' => OrderStatus::Paid,
        'placed_at' => now()->subDay(),
        'paid_at' => now()->subDay(),
        'grand_total' => 250_000,
    ]);
    $paid->items()->createMany([
        [
            'product_id' => $productA->id,
            'variant_id' => $variantA->id,
            'product_name' => 'A',
            'sku' => $variantA->sku,
            'unit_price' => 100_000,
            'original_unit_price' => 100_000,
            'quantity' => 2,
            'line_subtotal' => 200_000,
            'line_total' => 200_000,
        ],
        [
            'product_id' => $productB->id,
            'variant_id' => $variantB->id,
            'product_name' => 'B',
            'sku' => $variantB->sku,
            'unit_price' => 50_000,
            'original_unit_price' => 50_000,
            'quantity' => 1,
            'line_subtotal' => 50_000,
            'line_total' => 50_000,
        ],
    ]);

    // A second paid order in range carries a product outside the range window
    $other = Product::factory()->create(['name' => 'C']);
    $variantC = \App\Models\ProductVariant::factory()->forProduct($other)->create(['price_cents' => 10_000, 'stock' => 1]);
    $paid2 = Order::factory()->create([
        'status' => OrderStatus::Paid,
        'placed_at' => now(),
        'paid_at' => now(),
        'grand_total' => 30_000,
    ]);
    $paid2->items()->create([
        'product_id' => $other->id,
        'variant_id' => $variantC->id,
        'product_name' => 'C',
        'sku' => $variantC->sku,
        'unit_price' => 10_000,
        'original_unit_price' => 10_000,
        'quantity' => 3,
        'line_subtotal' => 30_000,
        'line_total' => 30_000,
    ]);

    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $this->getJson('/api/v1/admin/dashboard/best-sellers?limit=10')
        ->assertOk()
        ->assertJsonPath('data.0.product_id', $other->id)
        ->assertJsonPath('data.0.quantity', 3);
});

it('caps best-sellers limit at 20 by validating the request', function (): void {
    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $this->getJson('/api/v1/admin/dashboard/best-sellers?limit=500')
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});
