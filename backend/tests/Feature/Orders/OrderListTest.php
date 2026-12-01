<?php

use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function orderFor(User $user, string $status, int $daysAgo = 0): Order
{
    $variant = ProductVariant::factory()->forProduct(Product::factory()->active()->create())
        ->create(['price_cents' => 100_000]);

    $order = Order::factory()->forUser($user)->create([
        'placed_at' => now()->subDays($daysAgo),
        'status' => $status,
        'expires_at' => $status === 'awaiting_payment' ? now()->addMinutes(30) : null,
    ]);
    $order->items()->create([
        'product_id' => $variant->product_id,
        'variant_id' => $variant->id,
        'product_name' => $variant->product->name,
        'sku' => $variant->sku,
        'unit_price' => 100_000,
        'original_unit_price' => 100_000,
        'quantity' => 1,
        'line_subtotal' => 100_000,
        'line_total' => 100_000,
    ]);

    return $order;
}

function ordersAs(User $user): void
{
    test()->actingAs($user, 'web');
}

// —— auth & ownership ——————————————————————————————————————————————

it('requires authentication', function () {
    $this->getJson('/api/v1/orders')->assertUnauthorized();
});

it('lists only the caller’s own orders', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    ordersAs($me);

    orderFor($me, 'paid');
    orderFor($other, 'paid');

    $response = $this->getJson('/api/v1/orders');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

// —— status filter —————————————————————————————————————————————————

it('filters by each status group', function (string $group, array $statuses, array $excluded) {
    $user = User::factory()->create();
    ordersAs($user);

    foreach ($statuses as $s) {
        orderFor($user, $s);
    }
    foreach ($excluded as $s) {
        orderFor($user, $s);
    }

    $response = $this->getJson("/api/v1/orders?status={$group}");

    $response->assertOk()
        ->assertJsonCount(count($statuses), 'data');

    foreach ($response->json('data') as $item) {
        expect($item['status'])->toBeIn($statuses);
    }
})->with([
    'open' => ['open', ['pending', 'awaiting_payment'], ['paid', 'delivered']],
    'processing' => ['processing', ['paid', 'processing', 'packed'], ['cancelled']],
    'shipped' => ['shipped', ['shipped'], ['delivered']],
    'delivered' => ['delivered', ['delivered'], ['shipped']],
    'cancelled' => ['cancelled', ['cancelled'], ['paid']],
    'refunded' => ['refunded', ['refunded'], ['paid']],
]);

it('answers all statuses when no filter is given', function () {
    $user = User::factory()->create();
    ordersAs($user);
    orderFor($user, 'paid');
    orderFor($user, 'cancelled');

    $this->getJson('/api/v1/orders')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('rejects an invalid status group', function () {
    $user = User::factory()->create();
    ordersAs($user);

    $this->getJson('/api/v1/orders?status=bogus')->assertUnprocessable();
});

// —— search ————————————————————————————————————————————————————————

it('searches the order number as a prefix', function () {
    $user = User::factory()->create();
    ordersAs($user);
    $hit = orderFor($user, 'paid');
    $hit->update(['number' => 'ABC123TEST']);
    orderFor($user, 'paid');

    $this->getJson('/api/v1/orders?q=abc')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('folds Persian digits in the search box', function () {
    $user = User::factory()->create();
    ordersAs($user);
    $hit = orderFor($user, 'paid');
    $hit->update(['number' => 'XY1234567']);

    $this->getJson('/api/v1/orders?q=XY۱۲۳')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

// —— sorting & payload ——————————————————————————————————————————————

it('orders newest first', function () {
    $user = User::factory()->create();
    ordersAs($user);
    $old = orderFor($user, 'paid', 5);
    $new = orderFor($user, 'paid', 0);

    $response = $this->getJson('/api/v1/orders');

    expect($response->json('data.0.number'))->toBe($new->number)
        ->and($response->json('data.1.number'))->toBe($old->number);
});

it('carries per-group counts in meta', function () {
    $user = User::factory()->create();
    ordersAs($user);
    orderFor($user, 'awaiting_payment');
    orderFor($user, 'paid');
    orderFor($user, 'paid');
    orderFor($user, 'cancelled');

    $response = $this->getJson('/api/v1/orders');

    $response->assertOk();
    $counts = $response->json('meta.counts');
    expect($counts['all'])->toBe(4)
        ->and($counts['open'])->toBe(1)
        ->and($counts['processing'])->toBe(2)
        ->and($counts['cancelled'])->toBe(1);
});

it('exposes no address, phone or secrets in the list payload', function () {
    $user = User::factory()->create();
    ordersAs($user);
    orderFor($user, 'paid');

    $item = $this->getJson('/api/v1/orders')->json('data.0');
    expect($item)->not->toHaveKeys(['address_recipient_phone', 'address_recipient_name', 'idempotency_key', 'request_hash']);
});

it('does not N+1 on the list', function () {
    $user = User::factory()->create();
    ordersAs($user);
    for ($i = 0; $i < 5; $i++) {
        orderFor($user, 'paid');
    }

    DB::enableQueryLog();
    $this->getJson('/api/v1/orders');
    $count = count(DB::getQueryLog());

    expect($count)->toBeLessThan(15);
});

it('serves resolved storage urls for order item thumbnails in list and detail', function () {
    $user = User::factory()->create();
    ordersAs($user);
    $order = orderFor($user, 'paid');
    $order->items()->update(['image_path' => 'catalog/products/1/main.jpg']);

    $listPreviewUrl = $this->getJson('/api/v1/orders')->json('data.0.items_preview.0.image_url');
    $detailImageUrl = $this->getJson("/api/v1/orders/{$order->number}")->json('data.items.0.image_url');

    expect($listPreviewUrl)->toEndWith('/storage/catalog/products/1/main.jpg')
        ->and($detailImageUrl)->toEndWith('/storage/catalog/products/1/main.jpg');
});
