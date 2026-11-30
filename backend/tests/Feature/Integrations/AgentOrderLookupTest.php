<?php

use App\Enums\ApiClientScope;
use App\Models\Integrations\ApiClient;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(\App\Services\Settings\SettingService::class)->set('integrations.enabled', true);
    Cache::flush();
});

it('looks up order with valid phone_last4 and verifies strict data minimization', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::OrdersLookup->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $user = User::factory()->create(['name' => 'Daniel Carter']);
    $product = Product::factory()->create(['name' => 'Smartwatch']);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'WATCH-01']);

    $order = Order::factory()->create([
        'user_id' => $user->id,
        'number' => 'ORD-987654',
        'status' => 'paid',
        'subtotal' => 5000000,
        'shipping_total' => 100000,
        'grand_total' => 5100000,
        'address_province' => 'Texas',
        'address_city' => 'Austin',
        'address_recipient_name' => 'Daniel Carter',
        'address_recipient_phone' => '09351234567',
        'customer_phone' => '09351234567',
        'customer_email' => 'daniel@example.com',
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'product_name' => 'Smartwatch',
        'sku' => 'WATCH-01',
        'unit_price' => 5000000,
        'original_unit_price' => 5000000,
        'quantity' => 1,
        'line_subtotal' => 5000000,
        'line_total' => 5000000,
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/orders/lookup', [
            'order_number' => 'ORD-987654',
            'phone_last4' => '4567',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.order.number', 'ORD-987654')
        ->assertJsonPath('data.order.status', 'paid')
        ->assertJsonPath('data.order.province', 'Texas')
        ->assertJsonPath('data.order.city', 'Austin')
        ->assertJsonPath('data.order.items.0.sku', 'WATCH-01');

    $orderData = $response->json('data.order');
    expect(array_key_exists('phone', $orderData))->toBeFalse()
        ->and(array_key_exists('customer_phone', $orderData))->toBeFalse()
        ->and(array_key_exists('email', $orderData))->toBeFalse()
        ->and(array_key_exists('customer_email', $orderData))->toBeFalse()
        ->and(array_key_exists('address_line', $orderData))->toBeFalse();
});

it('looks up order with customer email', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::OrdersLookup->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $order = Order::factory()->create([
        'number' => 'ORD-112233',
        'customer_email' => 'customer@test.com',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/orders/lookup', [
            'order_number' => 'ORD-112233',
            'email' => 'CUSTOMER@test.com', // Case-insensitive match
        ]);

    $response->assertOk()
        ->assertJsonPath('data.order.number', 'ORD-112233');
});

it('returns generic 404 for invalid order number or mismatched verification', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::OrdersLookup->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    Order::factory()->create([
        'number' => 'ORD-EXISTING',
        'address_recipient_phone' => '+15551111111',
    ]);

    // 1. Order exists but wrong phone last4
    $resWrongPhone = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/orders/lookup', [
            'order_number' => 'ORD-EXISTING',
            'phone_last4' => '9999',
        ]);

    $resWrongPhone->assertNotFound()
        ->assertJsonPath('errors.0.message', 'Order not found.');

    // 2. Order does not exist
    $resNoOrder = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/orders/lookup', [
            'order_number' => 'ORD-NON-EXISTENT',
            'phone_last4' => '1111',
        ]);

    $resNoOrder->assertNotFound()
        ->assertJsonPath('errors.0.message', 'Order not found.');
});

it('enforces lockout after 5 consecutive failed lookups within 15 minutes', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::OrdersLookup->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    // Perform 5 failed lookups
    for ($i = 0; $i < 5; $i++) {
        $this->withHeader('Authorization', 'Bearer ' . $key)
            ->postJson('/api/v1/agent/orders/lookup', [
                'order_number' => 'ORD-FAIL-' . $i,
                'phone_last4' => '0000',
            ])->assertNotFound();
    }

    // 6th lookup must be locked out with 429 and Retry-After header
    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->postJson('/api/v1/agent/orders/lookup', [
            'order_number' => 'ORD-ANY',
            'phone_last4' => '0000',
        ]);

    $response->assertStatus(429)
        ->assertJsonPath('errors.0.code', 'ORDER_LOOKUP_LOCKED')
        ->assertHeader('Retry-After');
});
