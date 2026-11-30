<?php

namespace Tests\Feature\Returns;

use App\Enums\OrderStatus;
use App\Models\InventoryTransaction;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Models\User;
use App\Support\Admin\AdminPermissions;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('verifies products have is_returnable and return_window_days columns', function () {
    $product = Product::factory()->create([
        'is_returnable' => false,
        'return_window_days' => 14,
    ]);

    $fresh = Product::find($product->id);
    expect($fresh->is_returnable)->toBeFalse()
        ->and($fresh->return_window_days)->toBe(14);
});

it('verifies order_items snapshot returnable policy', function () {
    $user = User::factory()->create();
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $order = Order::factory()->create(['user_id' => $user->id]);

    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'sku' => 'TEST-SKU-123',
        'product_name' => 'Test Product',
        'unit_price' => 10_000,
        'original_unit_price' => 10_000,
        'quantity' => 1,
        'line_subtotal' => 10_000,
        'line_total' => 10_000,
        'returnable_snapshot' => false,
        'return_window_days_snapshot' => 10,
    ]);

    $fresh = OrderItem::find($item->id);
    expect($fresh->returnable_snapshot)->toBeFalse()
        ->and($fresh->return_window_days_snapshot)->toBe(10);
});

it('verifies orders delivered_at column and transition updates', function () {
    $order = Order::factory()->create([
        'status' => OrderStatus::Shipped,
        'delivered_at' => null,
    ]);

    app(\App\Actions\Orders\TransitionOrderStatusAction::class)->execute(
        order: $order,
        to: OrderStatus::Delivered,
        note: 'Delivered by courier',
    );

    $order->refresh();
    expect($order->delivered_at)->not->toBeNull()
        ->and($order->status)->toBe(OrderStatus::Delivered);
});

it('prevents restocking the same return_item_id twice via unique constraint on inventory_transactions', function () {
    $variant = ProductVariant::factory()->create();
    $user = User::factory()->create();
    $order = Order::factory()->create(['user_id' => $user->id]);
    $returnRequest = ReturnRequest::create([
        'number' => 'RT-TEST1234',
        'order_id' => $order->id,
        'user_id' => $user->id,
        'status' => 'received',
    ]);

    $returnItem = ReturnItem::create([
        'return_request_id' => $returnRequest->id,
        'quantity' => 1,
        'reason_code' => 'defective',
        'condition' => 'unopened',
    ]);

    // First restock transaction
    InventoryTransaction::create([
        'variant_id' => $variant->id,
        'type' => InventoryTransaction::TYPE_RESTOCK,
        'quantity' => 1,
        'return_item_id' => $returnItem->id,
        'stock_before' => 0,
        'stock_after' => 1,
        'reserved_before' => 0,
        'reserved_after' => 0,
    ]);

    // Second restock with the same return_item_id must fail due to unique constraint!
    expect(function () use ($variant, $returnItem) {
        InventoryTransaction::create([
            'variant_id' => $variant->id,
            'type' => InventoryTransaction::TYPE_RESTOCK,
            'quantity' => 1,
            'return_item_id' => $returnItem->id,
            'stock_before' => 1,
            'stock_after' => 2,
            'reserved_before' => 0,
            'reserved_after' => 0,
        ]);
    })->toThrow(QueryException::class);
});

it('verifies AdminPermissions includes returns and refunds roles', function () {
    expect(AdminPermissions::ALL)->toContain('returns.view')
        ->toContain('returns.process')
        ->toContain('returns.refund')
        ->toContain('refunds.view');

    $orderManagerPerms = AdminPermissions::rolePermissions('order_manager');
    expect($orderManagerPerms)->toContain('returns.view')
        ->toContain('returns.process')
        ->toContain('refunds.view')
        ->not->toContain('returns.refund'); // Order Manager cannot execute refunds!
});
