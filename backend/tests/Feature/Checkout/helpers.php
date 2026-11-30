<?php

/*
|--------------------------------------------------------------------------
| Shared checkout test fixtures
|--------------------------------------------------------------------------
|
| Every checkout feature test needs the same world: provinces/cities to
| address against, shipping methods to choose from, coupons to evaluate,
| and products with real stock. These helpers build that world once per
| test instead of repeating the scaffolding in every file.
|
*/

use App\Models\Address;
use App\Models\City;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\ShippingMethod;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * A buyable product + variant with known price and stock.
 *
 * @return array{Product, ProductVariant}
 */
function checkoutBuyable(int $price = 1_000_000, int $stock = 10): array
{
    $product = Product::factory()->active()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create([
        'price_cents' => $price,
        'stock' => $stock,
        'is_active' => true,
    ]);

    return [$product, $variant];
}

/**
 * The reference data every checkout test needs: California with a city,
 * New York as a second state, standard/express shipping methods, a
 * California-only local courier, and a small set of coupons.
 */
function checkoutWorld(): array
{
    $california = Province::firstOrCreate(['slug' => 'california'], ['name' => 'California']);
    $sfCity = City::firstOrCreate(['province_id' => $california->id, 'name' => 'San Francisco']);
    $newYork = Province::firstOrCreate(['slug' => 'new-york'], ['name' => 'New York']);
    $nycCity = City::firstOrCreate(['province_id' => $newYork->id, 'name' => 'New York City']);

    $standard = ShippingMethod::firstOrCreate(['code' => 'std'], [
        'name' => 'Standard Shipping', 'base_cost' => 50_000, 'is_active' => true,
    ]);
    ShippingMethod::firstOrCreate(['code' => 'express'], [
        'name' => 'Express Shipping', 'base_cost' => 80_000, 'is_active' => true,
    ]);
    $courier = ShippingMethod::firstOrCreate(['code' => 'courier-local'], [
        'name' => 'Local Courier', 'base_cost' => 60_000, 'is_active' => true,
    ]);
    if (! $courier->provinces()->where('provinces.id', $california->id)->exists()) {
        $courier->provinces()->attach($california->id);
    }

    Coupon::firstOrCreate(['code' => 'OFF10'], [
        'type' => Coupon::TYPE_FIXED, 'value' => 10_000, 'is_active' => true,
    ]);

    return [
        'california' => $california, 'sfCity' => $sfCity,
        'newYork' => $newYork, 'nycCity' => $nycCity,
        'standard' => $standard, 'courier' => $courier,
    ];
}

/**
 * An address for the user inside the world.
 */
function checkoutAddress(User $user, ?Province $province = null, ?City $city = null): Address
{
    $world = checkoutWorld();
    $province ??= $world['california'];
    $city ??= $world['sfCity'];

    return Address::create([
        'user_id' => $user->id,
        'recipient_name' => 'Test Recipient',
        'recipient_phone' => '+15553456789',
        'province_id' => $province->id,
        'city_id' => $city->id,
        'address_line' => '548 Market Street, Suite 400',
        'postal_code' => '94104',
        'is_default' => true,
    ]);
}

/**
 * The payload a checkout POST needs.
 */
function orderPayload(Address $address, int $expectedTotal, ?string $coupon = null, string $shipping = 'std'): array
{
    return array_filter([
        'address_id' => $address->id,
        'shipping_method_code' => $shipping,
        'coupon_code' => $coupon,
        'expected_total' => $expectedTotal,
    ], fn ($v) => $v !== null);
}

/**
 * Assert that a 422 envelope carries the structured checkout error code.
 *
 * ValidationException->withMessages(['field' => ['code']]) lands in the
 * envelope as {code: 'VALIDATION_ERROR', message: '<code>', field:
 * '<field>'} — the domain code travels in `message`.
 */
function expectError($response, string $field, string $code): void
{
    $errors = collect($response->json('errors'));
    expect($errors->contains(
        fn ($e) => ($e['field'] ?? null) === $field && ($e['message'] ?? null) === $code
    ))->toBeTrue();
}

/**
 * An order already placed, ready to be paid.
 *
 * @return array{User, \App\Models\Orders\Order}
 */
function placedOrder(): array
{
    checkoutWorld();
    $user = User::factory()->create();
    test()->actingAs($user, 'web');

    [$product, $variant] = checkoutBuyable(1_000_000);
    test()->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
    $address = checkoutAddress($user);
    $expected = test()->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id, 'shipping_method_code' => 'std',
    ])->json('data.grand_total');

    test()->postJson('/api/v1/checkout/orders',
        orderPayload($address, $expected),
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertCreated();

    return [$user, \App\Models\Orders\Order::latest('id')->first()];
}
