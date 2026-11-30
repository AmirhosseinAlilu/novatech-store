<?php

use App\Models\InventoryTransaction;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function variantWith(int $stock, int $reserved = 0): ProductVariant
{
    return ProductVariant::factory()
        ->forProduct(Product::factory()->active()->create())
        ->create(['stock' => $stock, 'reserved' => $reserved, 'price_cents' => 100_000]);
}

function orderItemFor(ProductVariant $variant, int $quantity = 1): OrderItem
{
    $order = Order::factory()->create();
    return $order->items()->create([
        'product_id' => $variant->product_id,
        'variant_id' => $variant->id,
        'product_name' => $variant->product->name,
        'sku' => $variant->sku,
        'unit_price' => $variant->price_cents,
        'original_unit_price' => $variant->price_cents,
        'quantity' => $quantity,
        'line_subtotal' => $variant->price_cents * $quantity,
        'line_total' => $variant->price_cents * $quantity,
    ]);
}

it('reports available stock as stock minus reserved', function () {
    $variant = variantWith(10, 3);
    expect($variant->availableStock())->toBe(7);
});

it('never reports negative available stock', function () {
    // reserved <= stock is enforced by a DB CHECK, so an over-reserved
    // variant can only exist in memory — that is where the clamp matters.
    $variant = variantWith(2);
    $variant->reserved = 5;
    expect($variant->availableStock())->toBe(0);
});

it('reserves stock and writes a ledger row', function () {
    $variant = variantWith(10);
    $item = orderItemFor($variant, 2);

    expect(app(InventoryService::class)->reserve($variant, 2, $item))->toBeTrue();

    $variant->refresh();
    expect($variant->reserved)->toBe(2)
        ->and($variant->stock)->toBe(10);

    $tx = InventoryTransaction::where('order_item_id', $item->id)->where('type', 'reserve')->first();
    expect($tx)->not->toBeNull()
        ->and($tx->quantity)->toBe(2)
        ->and($tx->reserved_before)->toBe(0)
        ->and($tx->reserved_after)->toBe(2);
});

it('refuses to reserve more than available', function () {
    $variant = variantWith(3);

    expect(app(InventoryService::class)->reserve($variant, 4, orderItemFor($variant)))->toBeFalse();

    expect($variant->refresh()->reserved)->toBe(0)
        ->and(InventoryTransaction::count())->toBe(0);
});

it('reserves the exact available amount', function () {
    $variant = variantWith(5);

    expect(app(InventoryService::class)->reserve($variant, 5, orderItemFor($variant)))->toBeTrue();
    expect($variant->refresh()->availableStock())->toBe(0);
});

it('releases stock back to available', function () {
    $variant = variantWith(10, 4);
    $item = orderItemFor($variant, 3);

    app(InventoryService::class)->release($variant, 3, $item);

    expect($variant->refresh()->reserved)->toBe(1);

    $tx = InventoryTransaction::where('order_item_id', $item->id)->where('type', 'release')->first();
    expect($tx)->not->toBeNull()
        ->and($tx->reserved_before)->toBe(4)
        ->and($tx->reserved_after)->toBe(1);
});

it('clamps a release at zero rather than going negative', function () {
    $variant = variantWith(10, 1);

    app(InventoryService::class)->release($variant, 5, orderItemFor($variant));

    expect($variant->refresh()->reserved)->toBe(0);
});

it('commits a reservation into a sale', function () {
    $variant = variantWith(10, 2);
    $item = orderItemFor($variant, 2);

    app(InventoryService::class)->commit($variant, 2, $item);

    $variant->refresh();
    expect($variant->stock)->toBe(8)
        ->and($variant->reserved)->toBe(0);

    $tx = InventoryTransaction::where('order_item_id', $item->id)->where('type', 'commit')->first();
    expect($tx)->not->toBeNull()
        ->and($tx->stock_before)->toBe(10)
        ->and($tx->stock_after)->toBe(8);
});

it('rejects a second reserve on the same order item', function () {
    $variant = variantWith(20);
    $item = orderItemFor($variant);
    $service = app(InventoryService::class);

    $service->reserve($variant, 1, $item);
    $service->reserve($variant, 1, $item);
})->throws(\Illuminate\Database\UniqueConstraintViolationException::class);

it('restocks a variant and writes the ledger row', function () {
    $variant = variantWith(5, 2);

    app(InventoryService::class)->restock($variant, 7);

    $variant->refresh();
    expect($variant->stock)->toBe(12)
        ->and($variant->reserved)->toBe(2);

    $tx = InventoryTransaction::where('variant_id', $variant->id)->where('type', 'restock')->first();
    expect($tx)->not->toBeNull()
        ->and($tx->stock_after)->toBe(12);
});

it('enforces the reserved <= stock check constraint', function () {
    // Bypassing the service — straight SQL, the way a bug would write it —
    // to prove the database itself refuses the inconsistency.
    $variant = variantWith(5);

    \Illuminate\Support\Facades\DB::table('product_variants')
        ->where('id', $variant->id)
        ->update(['reserved' => 10]);
})->throws(\Illuminate\Database\QueryException::class);
