<?php

use App\Models\Address;
use App\Models\City;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function summaryUser(): array
{
    checkoutWorld();
    $user = User::factory()->create();
    test()->actingAs($user, 'web');
    return [$user];
}

it('requires authentication', function () {
    $this->postJson('/api/v1/checkout/summary', [])->assertUnauthorized();
});

it('answers 422 for an empty cart', function () {
    summaryUser();

    $this->postJson('/api/v1/checkout/summary', [])
        ->assertUnprocessable();
});

it('prices the server cart without trusting client input', function () {
    [$user] = summaryUser();
    [$product, $variant] = checkoutBuyable(1_000_000);

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2])->assertCreated();

    $response = $this->postJson('/api/v1/checkout/summary', [
        // Client-sent price fields are ignored — the server resolves every
        // number itself.
        'price' => 1,
        'total' => 1,
        'shipping_method_code' => 'std',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.subtotal', 2_000_000)
        ->assertJsonPath('data.grand_total', 2_000_000 + 50_000);
});

it('applies a valid coupon', function () {
    [$user] = summaryUser();
    [$product, $variant] = checkoutBuyable(1_000_000);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

    $response = $this->postJson('/api/v1/checkout/summary', ['coupon_code' => 'OFF10']);

    $response->assertOk()
        ->assertJsonPath('data.coupon_discount_total', 10_000)
        ->assertJsonPath('data.coupon_error', null);
});

it('returns the coupon error code without failing the summary', function () {
    [$user] = summaryUser();
    [$product, $variant] = checkoutBuyable(1_000_000);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

    $response = $this->postJson('/api/v1/checkout/summary', ['coupon_code' => 'NOPE']);

    $response->assertOk()
        ->assertJsonPath('data.coupon_error', 'coupon_not_found')
        ->assertJsonPath('data.coupon_discount_total', 0);
});

it('normalises a Persian-typed coupon code', function () {
    [$user] = summaryUser();
    [$product, $variant] = checkoutBuyable(1_000_000);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

    // Persian zero inside the code — the same code a Persian keyboard
    // produces.
    $response = $this->postJson('/api/v1/checkout/summary', ['coupon_code' => 'off1۰']);

    $response->assertOk()
        ->assertJsonPath('data.coupon_discount_total', 10_000);
});

it('marks a province-restricted shipping option unavailable', function () {
    [$user] = summaryUser();
    [$product, $variant] = checkoutBuyable(100_000);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

    $newYork = Province::where('slug', 'new-york')->first();
    $nycCity = City::where('province_id', $newYork->id)->first();
    $address = Address::create([
        'user_id' => $user->id,
        'recipient_name' => 'Test User',
        'recipient_phone' => '+15553456789',
        'province_id' => $newYork->id,
        'city_id' => $nycCity->id,
        'address_line' => '350 Fifth Avenue, Suite 12',
        'postal_code' => '10118',
    ]);

    $response = $this->postJson('/api/v1/checkout/summary', [
        'address_id' => $address->id,
    ]);

    $response->assertOk();
    $options = collect($response->json('data.shipping_options'))->keyBy('code');
    expect($options['courier-local']['available'])->toBeFalse()
        ->and($options['std']['available'])->toBeTrue();
});

it('is stateless — two calls leave no order or usage behind', function () {
    [$user] = summaryUser();
    [$product, $variant] = checkoutBuyable(100_000);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

    $this->postJson('/api/v1/checkout/summary', ['coupon_code' => 'OFF10'])->assertOk();
    $this->postJson('/api/v1/checkout/summary', ['coupon_code' => 'OFF10'])->assertOk();

    expect(\App\Models\Orders\Order::count())->toBe(0)
        ->and(\App\Models\CouponUsage::count())->toBe(0);
});
