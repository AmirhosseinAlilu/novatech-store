<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns the ten latest placed orders for the dashboard widget', function (): void {
    $customer = \App\Models\User::factory()->create(['name' => 'Test Customer']);
    Order::factory()->forUser($customer)->create([
        'status' => OrderStatus::Paid,
        'placed_at' => now()->subHour(),
        'paid_at' => now(),
        'grand_total' => 250_000,
    ]);

    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $this->getJson('/api/v1/admin/dashboard/recent-orders')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.customer', 'Test Customer')
        ->assertJsonPath('data.0.grand_total', 250_000)
        ->assertJsonPath('data.0.status', 'paid');
});

it('returns only low stock variants at or under the threshold', function (): void {
    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $product = Product::factory()->active()->create();
    $low = ProductVariant::factory()->forProduct($product)->create(['stock' => 2, 'reserved' => 0]);
    $fine = ProductVariant::factory()->forProduct($product)->create(['stock' => 100, 'reserved' => 0]);

    $this->getJson('/api/v1/admin/dashboard/low-stock')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.variant_id', $low->id)
        ->assertJsonPath('data.0.available', 2);
});

it('excludes refunded and cancelled orders from revenue', function (): void {
    Order::factory()->create([
        'status' => OrderStatus::Refunded,
        'placed_at' => now()->subDay(),
        'paid_at' => now()->subDay(),
        'grand_total' => 9_000_000,
    ]);

    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $this->getJson('/api/v1/admin/dashboard/summary?range=7d')
        ->assertOk()
        ->assertJsonPath('data.revenue', 0)
        ->assertJsonPath('data.refunded_total', 9_000_000);
});
