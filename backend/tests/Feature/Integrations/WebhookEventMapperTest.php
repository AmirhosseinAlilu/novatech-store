<?php

use App\Models\Address;
use App\Models\City;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use App\Services\Integrations\WebhookEventMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('enforces strict data minimization on mapped order events', function () {
    $province = Province::create(['name' => 'California', 'slug' => 'california']);
    $city = City::create(['province_id' => $province->id, 'name' => 'San Francisco']);

    $user = User::factory()->create([
        'name' => 'Alex Morgan',
        'email' => 'alex@example.com',
    ]);

    $address = Address::create([
        'user_id' => $user->id,
        'province_id' => $province->id,
        'city_id' => $city->id,
        'recipient_name' => 'Alex Morgan',
        'recipient_phone' => '+15553456789',
        'postal_code' => '94104',
        'address_line' => '548 Market Street, Suite 400',
    ]);

    $product = Product::factory()->create(['name' => 'Smartphone Pro']);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'PHONE-X']);

    $order = Order::factory()->create([
        'user_id' => $user->id,
        'number' => 'ORD-123456',
        'status' => 'paid',
        'subtotal' => 100000,
        'coupon_discount_total' => 5000,
        'shipping_total' => 599,
        'tax_total' => 0,
        'grand_total' => 95599,
        'address_province' => 'California',
        'address_city' => 'San Francisco',
        'address_recipient_name' => 'Alex Morgan',
        'address_recipient_phone' => '+15553456789',
        'customer_name' => 'Alex Morgan',
        'customer_phone' => '+15553456789',
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'product_name' => $product->name,
        'sku' => $variant->sku,
        'unit_price' => 100000,
        'original_unit_price' => 100000,
        'quantity' => 1,
        'line_subtotal' => 100000,
        'line_total' => 100000,
    ]);

    // 1. Standard minimized payload without contact data
    $payload = WebhookEventMapper::mapOrder($order, includeContact: false);

    expect($payload['number'])->toBe('ORD-123456')
        ->and($payload['status'])->toBe('paid')
        ->and($payload['totals']['grand_total'])->toBe(95599)
        ->and($payload['items'])->toHaveCount(1)
        ->and($payload['province'])->toBe('California')
        ->and($payload['city'])->toBe('San Francisco')
        ->and(array_key_exists('customer', $payload))->toBeFalse()
        ->and(array_key_exists('phone', $payload))->toBeFalse()
        ->and(array_key_exists('email', $payload))->toBeFalse()
        ->and(array_key_exists('address_line', $payload))->toBeFalse();

    // 2. Payload with include_contact=true provides masked phone only
    $payloadWithContact = WebhookEventMapper::mapOrder($order, includeContact: true);

    expect($payloadWithContact['customer']['phone_masked'])->toBe('***6789')
        ->and($payloadWithContact['customer']['display_name'])->toBe('Alex Morgan')
        ->and(array_key_exists('email', $payloadWithContact['customer']))->toBeFalse()
        ->and(array_key_exists('address', $payloadWithContact['customer']))->toBeFalse();
});

it('sanitizes untrusted text in review and question events', function () {
    $product = Product::factory()->create(['name' => 'Test Product']);
    $user = User::factory()->create();

    // Text containing zero-width non-standard chars, null byte, and bidirectional overrides
    $hostileText = "Great product\u{202E}override\u{202C} with control chars\0 " . str_repeat('a', 400);

    $review = Review::create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'rating' => 5,
        'body' => $hostileText,
        'status' => 'approved',
    ]);

    $payload = WebhookEventMapper::mapReview($review);

    expect($payload['rating'])->toBe(5)
        ->and($payload['product_slug'])->toBe($product->slug)
        ->and(mb_strlen($payload['untrusted']['text'], 'UTF-8'))->toBeLessThanOrEqual(300)
        ->and(str_contains($payload['untrusted']['text'], "\0"))->toBeFalse();
});
