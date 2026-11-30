<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Reviews\ReviewEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function eligibility(?User $user, Product $product): array
{
    return app(ReviewEligibilityService::class)->check($user, $product);
}

// —— authentication ————————————————————————————————————————————————

it('refuses a guest', function () {
    $product = reviewableProduct();

    $result = eligibility(null, $product);

    expect($result['can_review'])->toBeFalse()
        ->and($result['reason'])->toBe('not_authenticated');
});

// —— product state ——————————————————————————————————————————————————

it('refuses on an unpublished product', function () {
    $user = User::factory()->create();
    $product = Product::factory()->draft()->create();

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeFalse()
        ->and($result['reason'])->toBe('product_unavailable');
});

it('refuses on a deleted product', function () {
    $user = User::factory()->create();
    $product = reviewableProduct();
    $product->delete();

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeFalse()
        ->and($result['reason'])->toBe('product_unavailable');
});

// —— purchase evidence —————————————————————————————————————————————

it('refuses a user who never bought the product', function () {
    $user = User::factory()->create();
    $product = reviewableProduct();

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeFalse()
        ->and($result['reason'])->toBe('not_purchased');
});

it('refuses for ineligible order statuses', function (string $status) {
    $user = User::factory()->create();
    $product = reviewableProduct();

    $order = Order::factory()->forUser($user)->create(['status' => $status]);
    $order->items()->create([
        'product_id' => $product->id,
        'variant_id' => $product->variants()->first()->id,
        'product_name' => $product->name,
        'sku' => 'S',
        'unit_price' => 1,
        'original_unit_price' => 1,
        'quantity' => 1,
        'line_subtotal' => 1,
        'line_total' => 1,
    ]);

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeFalse()
        ->and($result['reason'])->toBe('not_purchased');
})->with(['pending', 'awaiting_payment', 'cancelled', 'failed', 'refunded']);

it('accepts a paid order', function () {
    [$user, $order] = reviewerWithPurchase(reviewableProduct());
    $product = $order->items->first()->product;

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeTrue()
        ->and($result['reason'])->toBe('ok')
        ->and($result['order_id'])->toBe($order->id);
});

it('accepts any eligible status', function (string $status) {
    $user = User::factory()->create();
    $product = reviewableProduct();

    $order = Order::factory()->forUser($user)->create(['status' => $status]);
    $order->items()->create([
        'product_id' => $product->id,
        'variant_id' => $product->variants()->first()->id,
        'product_name' => $product->name,
        'sku' => 'S',
        'unit_price' => 1,
        'original_unit_price' => 1,
        'quantity' => 1,
        'line_subtotal' => 1,
        'line_total' => 1,
    ]);

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeTrue()
        ->and($result['reason'])->toBe('ok');
})->with(['paid', 'processing', 'packed', 'shipped', 'delivered']);

it('counts a different variant of the same product', function () {
    $user = User::factory()->create();
    $product = Product::factory()->active()->create();
    $v1 = ProductVariant::factory()->forProduct($product)->create();
    $v2 = ProductVariant::factory()->forProduct($product)->create();

    $order = Order::factory()->forUser($user)->paid()->create();
    $order->items()->create([
        'product_id' => $product->id,
        'variant_id' => $v2->id,
        'product_name' => $product->name,
        'sku' => 'S2',
        'unit_price' => 1,
        'original_unit_price' => 1,
        'quantity' => 1,
        'line_subtotal' => 1,
        'line_total' => 1,
    ]);

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeTrue();
});

it('refuses when the user already reviewed the product', function () {
    [$user, $order] = reviewerWithPurchase(reviewableProduct());
    $product = $order->items->first()->product;

    \App\Models\Review::factory()->forProduct($product)->byUser($user)->approved()->create();

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeFalse()
        ->and($result['reason'])->toBe('already_reviewed')
        ->and($result['my_review'])->not->toBeNull();
});

it('allows anyone when require_purchase is off, but not verified', function () {
    config(['shop.reviews.require_purchase' => false]);
    $user = User::factory()->create();
    $product = reviewableProduct();

    $result = eligibility($user, $product);

    expect($result['can_review'])->toBeTrue()
        ->and($result['reason'])->toBe('ok')
        ->and($result['order_id'])->toBeNull();
});
