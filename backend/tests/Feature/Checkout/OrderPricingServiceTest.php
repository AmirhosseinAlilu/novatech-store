<?php

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Checkout\OrderPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pricedVariant(int $price, ?int $compare = null): ProductVariant
{
    return ProductVariant::factory()
        ->forProduct(Product::factory()->active()->create())
        ->create([
            'price_cents' => $price,
            'compare_price_cents' => $compare,
            'stock' => 50,
            'is_active' => true,
        ]);
}

function shippingMethod(array $attrs = []): ShippingMethod
{
    return ShippingMethod::create(array_merge([
        'code' => 'm'.fake()->unique()->numberBetween(100, 999),
        'name' => 'Shipping Method',
        'base_cost' => 50_000,
        'is_active' => true,
    ], $attrs));
}

function buildPricing(array $cartLines, ?ShippingMethod $method = null, ?Coupon $coupon = null, ?User $user = null, ?int $provinceId = null): array
{
    return app(OrderPricingService::class)->build($cartLines, $method, $coupon, $user, $provinceId);
}

it('computes subtotal, product discount and grand total', function () {
    $variant = pricedVariant(1_000_000, 1_200_000);
    $lines = [['variant' => $variant, 'quantity' => 2]];

    $r = buildPricing($lines);

    expect($r['subtotal'])->toBe(2_400_000)
        ->and($r['product_discount_total'])->toBe(400_000)
        ->and($r['coupon_discount_total'])->toBe(0)
        ->and($r['shipping_total'])->toBe(0)
        ->and($r['tax_total'])->toBe(0)
        ->and($r['grand_total'])->toBe(2_000_000);
});

it('adds the shipping cost', function () {
    $variant = pricedVariant(100_000);
    $method = shippingMethod(['base_cost' => 50_000]);

    $r = buildPricing([['variant' => $variant, 'quantity' => 1]], $method);

    expect($r['shipping_total'])->toBe(50_000)
        ->and($r['grand_total'])->toBe(150_000);
});

it('makes shipping free over the free_over threshold', function () {
    $variant = pricedVariant(600_000);
    $method = shippingMethod(['base_cost' => 50_000, 'free_over' => 500_000]);

    $r = buildPricing([['variant' => $variant, 'quantity' => 1]], $method);

    expect($r['shipping_total'])->toBe(0)
        ->and($r['grand_total'])->toBe(600_000);
});

it('applies a coupon and keeps the grand total invariant', function () {
    $variant = pricedVariant(1_000_000);
    $method = shippingMethod(['base_cost' => 50_000]);
    $coupon = Coupon::create([
        'code' => 'OFF100', 'type' => Coupon::TYPE_FIXED, 'value' => 100_000, 'is_active' => true,
    ]);

    $r = buildPricing([['variant' => $variant, 'quantity' => 1]], $method, $coupon, User::factory()->create());

    expect($r['coupon_discount_total'])->toBe(100_000)
        ->and($r['grand_total'])
        ->toBe($r['subtotal'] - $r['product_discount_total'] - $r['coupon_discount_total'] + $r['shipping_total'] + $r['tax_total']);
});

it('allocates the coupon discount back across the eligible lines', function () {
    $v1 = pricedVariant(100_000);
    $v2 = pricedVariant(100_000);
    $coupon = Coupon::create([
        'code' => 'OFF30', 'type' => Coupon::TYPE_FIXED, 'value' => 30_000, 'is_active' => true,
    ]);

    $r = buildPricing([
        ['variant' => $v1, 'quantity' => 1],
        ['variant' => $v2, 'quantity' => 1],
    ], null, $coupon, User::factory()->create());

    $perLine = array_column($r['lines'], 'coupon_discount');
    expect(array_sum($perLine))->toBe(30_000);
});

it('computes tax on the discounted subtotal, not shipping', function () {
    config(['shop.tax.rate_percent' => 10]);

    $variant = pricedVariant(1_000_000);
    $method = shippingMethod(['base_cost' => 100_000]);

    $r = buildPricing([['variant' => $variant, 'quantity' => 1]], $method);

    // 10% of 1,000,000 — shipping does not add to the tax base.
    expect($r['tax_total'])->toBe(100_000)
        ->and($r['grand_total'])->toBe(1_200_000);
});

it('produces no tax rows when the rate is zero', function () {
    config(['shop.tax.rate_percent' => 0]);

    $variant = pricedVariant(1_000_000);
    $r = buildPricing([['variant' => $variant, 'quantity' => 1]]);

    expect($r['tax_total'])->toBe(0);
    foreach ($r['lines'] as $line) {
        expect($line['tax_amount'])->toBe(0);
    }
});

it('marks a province-restricted method unavailable for other provinces', function () {
    $california = \App\Models\Province::firstOrCreate(['slug' => 'california'], ['name' => 'California']);
    $newYork = \App\Models\Province::firstOrCreate(['slug' => 'new-york'], ['name' => 'New York']);
    $courier = shippingMethod(['code' => 'courier', 'base_cost' => 60_000]);
    $courier->provinces()->attach($california->id);
    shippingMethod(['code' => 'post', 'base_cost' => 50_000]);

    $variant = pricedVariant(100_000);
    $r = buildPricing([['variant' => $variant, 'quantity' => 1]], null, null, null, $newYork->id);

    $options = collect($r['shipping_options'])->keyBy('code');
    expect($options['courier']['available'])->toBeFalse()
        ->and($options['courier']['cost'])->toBeNull()
        ->and($options['post']['available'])->toBeTrue();
});
