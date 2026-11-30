<?php

use App\Models\ProductVariant;
use App\Support\ProductPriceResolver;

beforeEach(function () {
    $this->resolver = new ProductPriceResolver;
});

test('a variant with no compare price has no discount', function () {
    $variant = new ProductVariant(['price_cents' => 1_000, 'compare_price_cents' => null]);

    expect($this->resolver->resolve($variant))->toBe([
        'price_cents' => 1000,
        'compare_at_cents' => null,
        'discount_percent' => null,
    ]);
});

test('a compare price higher than the price yields a discount', function () {
    $variant = new ProductVariant(['price_cents' => 800, 'compare_price_cents' => 1000]);

    expect($this->resolver->resolve($variant)['discount_percent'])->toBe(20);
});

test('a compare price below the price is not a discount', function () {
    $variant = new ProductVariant(['price_cents' => 1000, 'compare_price_cents' => 800]);

    expect($this->resolver->resolve($variant)['compare_at_cents'])->toBeNull()
        ->and($this->resolver->resolve($variant)['discount_percent'])->toBeNull();
});

test('rounding stays integer', function () {
    $variant = new ProductVariant(['price_cents' => 999, 'compare_price_cents' => 1000]);

    expect($this->resolver->resolve($variant)['discount_percent'])->toBe(0)
        ->toBeInt();
});
