<?php

use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Coupons\CouponService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function couponService(): CouponService
{
    return app(CouponService::class);
}

function coupon(array $attrs = []): Coupon
{
    return Coupon::create(array_merge([
        'code' => 'TEST'.fake()->unique()->numberBetween(1000, 9999),
        'type' => Coupon::TYPE_FIXED,
        'value' => 10_000,
        'is_active' => true,
    ], $attrs));
}

/*
 * Two priced lines — the shape CartPricingService::build produces, which is
 * what CouponService::evaluate consumes.
 */
function lines(array $totals, ?Product $product = null): array
{
    $product ??= Product::factory()->active()->create();

    return array_map(fn (int $total): array => [
        'variant_id' => ProductVariant::factory()->forProduct($product)->create()->id,
        'product' => ['id' => $product->id],
        'line_total' => $total,
    ], $totals);
}

// —— normalise ————————————————————————————————————————————————————

it('folds Persian digits and Arabic letters when normalising a code', function () {
    $service = couponService();

    expect($service->normalise('welcome1۰'))->toBe('WELCOME10')
        ->and($service->normalise('  abc  '))->toBe('ABC')
        ->and($service->normalise('كYك'))->toBe('KYK');
});

it('finds a code typed with a Persian keyboard', function () {
    $coupon = coupon(['code' => 'WELCOME10']);

    expect(couponService()->find('welcome1۰')?->id)->toBe($coupon->id);
});

it('returns null for an unknown code', function () {
    expect(couponService()->find('NOPE'))->toBeNull();
});

// —— fixed discounts ———————————————————————————————————————————————

it('applies a fixed discount up to the eligible total', function () {
    $c = coupon(['type' => Coupon::TYPE_FIXED, 'value' => 50_000]);
    $user = User::factory()->create();

    $result = couponService()->evaluate($c, lines([200_000]), 200_000, $user);

    expect($result['error'])->toBeNull()
        ->and($result['discount_total'])->toBe(50_000);
});

it('never discounts more than the eligible total', function () {
    $c = coupon(['type' => Coupon::TYPE_FIXED, 'value' => 500_000]);

    $result = couponService()->evaluate($c, lines([30_000]), 30_000, null);

    expect($result['discount_total'])->toBe(30_000);
});

// —— percentage discounts ——————————————————————————————————————————

it('applies a percentage discount', function () {
    $c = coupon(['type' => Coupon::TYPE_PERCENTAGE, 'value' => 10]);

    $result = couponService()->evaluate($c, lines([400_000]), 400_000, null);

    expect($result['discount_total'])->toBe(40_000);
});

it('caps a percentage discount at max_discount_amount', function () {
    $c = coupon([
        'type' => Coupon::TYPE_PERCENTAGE,
        'value' => 50,
        'max_discount_amount' => 100_000,
    ]);

    $result = couponService()->evaluate($c, lines([1_000_000]), 1_000_000, null);

    expect($result['discount_total'])->toBe(100_000);
});

it('splits the discount across lines so the shares sum exactly', function () {
    $c = coupon(['type' => Coupon::TYPE_FIXED, 'value' => 100_000]);
    $ls = lines([333_333, 333_333, 333_334]);

    $result = couponService()->evaluate($c, $ls, 1_000_000, null);

    expect($result['discount_total'])->toBe(100_000)
        ->and(array_sum($result['per_line']))->toBe(100_000);
});

// —— failure codes ————————————————————————————————————————————————

it('rejects an inactive coupon', function () {
    $c = coupon(['is_active' => false]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, null)['error'])
        ->toBe(CouponService::ERROR_INACTIVE);
});

it('rejects a coupon that has not started', function () {
    $c = coupon(['starts_at' => now()->addDay()]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, null)['error'])
        ->toBe(CouponService::ERROR_NOT_STARTED);
});

it('rejects an expired coupon', function () {
    $c = coupon(['expires_at' => now()->subMinute()]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, null)['error'])
        ->toBe(CouponService::ERROR_EXPIRED);
});

it('rejects a coupon below its minimum order amount', function () {
    $c = coupon(['min_order_amount' => 500_000]);

    $result = couponService()->evaluate($c, lines([100_000]), 100_000, null);

    expect($result['error'])->toBe(CouponService::ERROR_MIN_ORDER)
        ->and($result['meta']['required_amount'])->toBe(500_000);
});

it('accepts a coupon at exactly its minimum order amount', function () {
    $c = coupon(['min_order_amount' => 500_000]);

    expect(couponService()->evaluate($c, lines([500_000]), 500_000, null)['error'])
        ->toBeNull();
});

it('rejects a coupon past its global usage limit', function () {
    $c = coupon(['usage_limit' => 1]);
    $order = Order::factory()->create();
    CouponUsage::create([
        'coupon_id' => $c->id,
        'user_id' => User::factory()->create()->id,
        'order_id' => $order->id,
        'discount_amount' => 1_000,
    ]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, User::factory()->create())['error'])
        ->toBe(CouponService::ERROR_USAGE_LIMIT);
});

it('does not count a released usage toward the global limit', function () {
    $c = coupon(['usage_limit' => 1]);
    $order = Order::factory()->create();
    CouponUsage::create([
        'coupon_id' => $c->id,
        'user_id' => User::factory()->create()->id,
        'order_id' => $order->id,
        'discount_amount' => 1_000,
        'released_at' => now(),
    ]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, null)['error'])
        ->toBeNull();
});

it('rejects a coupon past its per-user limit', function () {
    $c = coupon(['usage_limit_per_user' => 1]);
    $user = User::factory()->create();
    $order = Order::factory()->create(['user_id' => $user->id]);
    CouponUsage::create([
        'coupon_id' => $c->id,
        'user_id' => $user->id,
        'order_id' => $order->id,
        'discount_amount' => 1_000,
    ]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, $user)['error'])
        ->toBe(CouponService::ERROR_USER_LIMIT);
});

it('lets a different user use a per-user-limited coupon', function () {
    $c = coupon(['usage_limit_per_user' => 1]);
    $other = User::factory()->create();
    $order = Order::factory()->create(['user_id' => $other->id]);
    CouponUsage::create([
        'coupon_id' => $c->id,
        'user_id' => $other->id,
        'order_id' => $order->id,
        'discount_amount' => 1_000,
    ]);

    expect(couponService()->evaluate($c, lines([10_000]), 10_000, User::factory()->create())['error'])
        ->toBeNull();
});

// —— restrictions ——————————————————————————————————————————————————

it('discounts only the lines a product-restricted coupon covers', function () {
    $eligible = Product::factory()->active()->create();
    $other = Product::factory()->active()->create();

    $c = coupon(['type' => Coupon::TYPE_FIXED, 'value' => 10_000]);
    $c->products()->attach($eligible->id);

    $ls = [
        ['variant_id' => 1, 'product' => ['id' => $eligible->id], 'line_total' => 100_000],
        ['variant_id' => 2, 'product' => ['id' => $other->id], 'line_total' => 200_000],
    ];

    $result = couponService()->evaluate($c, $ls, 300_000, null);

    expect($result['error'])->toBeNull()
        ->and($result['discount_total'])->toBe(10_000)
        ->and($result['per_line'])->toBe([0 => 10_000]);
});

it('covers a category coupon on products filed under a child category', function () {
    $parent = Category::factory()->create(['parent_id' => null]);
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    $product = Product::factory()->active()->create();
    $product->categories()->attach($child->id);

    $c = coupon(['type' => Coupon::TYPE_PERCENTAGE, 'value' => 20]);
    $c->categories()->attach($parent->id);

    $ls = [['variant_id' => 1, 'product' => ['id' => $product->id], 'line_total' => 100_000]];

    $result = couponService()->evaluate($c, $ls, 100_000, null);

    expect($result['error'])->toBeNull()
        ->and($result['discount_total'])->toBe(20_000);
});

it('answers not_applicable when a restricted coupon matches no line', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->active()->create(); // not in the category

    $c = coupon(['type' => Coupon::TYPE_FIXED, 'value' => 10_000]);
    $c->categories()->attach($category->id);

    $ls = [['variant_id' => 1, 'product' => ['id' => $product->id], 'line_total' => 100_000]];

    expect(couponService()->evaluate($c, $ls, 100_000, null)['error'])
        ->toBe(CouponService::ERROR_NOT_APPLICABLE);
});

it('answers zero discount cleanly for a null coupon', function () {
    $result = couponService()->evaluate(null, lines([10_000]), 10_000, null);

    expect($result['discount_total'])->toBe(0)
        ->and($result['error'])->toBeNull();
});
