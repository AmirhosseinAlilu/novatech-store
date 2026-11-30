<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// —— permitter ————————————————————————————————————————————

it('summarises revenue from paid-or-later orders in the range', function (): void {
    [
        ['status' => OrderStatus::Paid, 'placed_at' => now()->subDays(2)],
    ];
    $o = Order::factory()->create([
        'status' => OrderStatus::Paid,
        'placed_at' => now()->subDays(2),
        'grand_total' => 1_000_000,
        'paid_at' => now()->subDays(2),
    ]);
    $unpaid = Order::factory()->create([
        'status' => OrderStatus::Pending,
        'placed_at' => now()->subDays(2),
        'paid_at' => null,
        'grand_total' => 5_000_000,
    ]);
    $cancelled = Order::factory()->create([
        'status' => OrderStatus::Cancelled,
        'placed_at' => now()->subDays(2),
        'paid_at' => null,
        'grand_total' => 9_000_000,
    ]);

    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $this->getJson('/api/v1/admin/dashboard/summary?range=7d')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.revenue', 1_000_000)
        ->assertJsonPath('data.orders_count.pending', 1)
        ->assertJsonPath('data.products.published', 0);
});
