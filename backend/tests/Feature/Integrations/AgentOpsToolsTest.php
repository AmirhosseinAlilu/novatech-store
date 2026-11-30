<?php

use App\Enums\ApiClientScope;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Integrations\ApiClient;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Question;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(\App\Services\Settings\SettingService::class)->set('integrations.enabled', true);
});

it('lists variants with stock below threshold via inventory/low-stock', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::InventoryRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $product = Product::factory()->create(['name' => 'Running Shoes']);
    $low1 = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'SHOES-RED', 'stock' => 2, 'reserved' => 0, 'is_active' => true]);
    $low2 = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'SHOES-BLU', 'stock' => 5, 'reserved' => 2, 'is_active' => true]); // available 3
    $high = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'SHOES-BLK', 'stock' => 50, 'reserved' => 0, 'is_active' => true]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/inventory/low-stock?threshold=4');

    $response->assertOk()
        ->assertJsonPath('data.count', 2)
        ->assertJsonPath('data.items.0.sku', 'SHOES-RED')
        ->assertJsonPath('data.items.1.sku', 'SHOES-BLU');
});

it('aggregates daily shop metrics without customer PII via reports/daily', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::ReportsRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $user = User::factory()->create(['name' => 'Confidential Customer']);
    $category = Category::factory()->create(['name' => 'Digital Accessories']);
    $product = Product::factory()->create(['name' => 'Tablet']);
    $product->categories()->attach($category->id);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'TAB-10']);

    $today = now()->toDateString();

    $order1 = Order::factory()->create([
        'user_id' => $user->id,
        'status' => 'paid',
        'grand_total' => 12000000,
        'created_at' => now(),
    ]);

    OrderItem::create([
        'order_id' => $order1->id,
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'product_name' => 'Tablet',
        'sku' => 'TAB-10',
        'unit_price' => 12000000,
        'original_unit_price' => 12000000,
        'quantity' => 1,
        'line_subtotal' => 12000000,
        'line_total' => 12000000,
    ]);

    $order2 = Order::factory()->create([
        'user_id' => $user->id,
        'status' => 'cancelled',
        'grand_total' => 5000000,
        'created_at' => now(),
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/reports/daily?date=' . $today);

    $response->assertOk()
        ->assertJsonPath('data.report.orders_count', 2)
        ->assertJsonPath('data.report.paid_orders_count', 1)
        ->assertJsonPath('data.report.cancelled_orders_count', 1)
        ->assertJsonPath('data.report.gross_revenue', 12000000)
        ->assertJsonPath('data.report.top_categories.0.name', 'Digital Accessories');

    $report = $response->json('data.report');
    expect(array_key_exists('customer', $report))->toBeFalse()
        ->and(array_key_exists('users', $report))->toBeFalse();
});

it('wraps pending review text in untrusted container and sanitizes control characters', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::ReviewsRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $product = Product::factory()->create(['name' => 'Gaming Monitor']);
    $user = User::factory()->create();

    // Untrusted comment containing null byte and control character
    $maliciousComment = "Great display!\x00\x08 But price was high.";

    Review::factory()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'rating' => 4,
        'status' => 'pending',
        'body' => $maliciousComment,
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/reviews/pending');

    $response->assertOk()
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.reviews.0.product_name', 'Gaming Monitor')
        ->assertJsonPath('data.reviews.0.untrusted.text', 'Great display! But price was high.');
});

it('wraps unanswered question text in untrusted container', function () {
    $client = ApiClient::factory()->create([
        'scopes' => [ApiClientScope::ReviewsRead->value],
    ]);
    $key = 'shk_testing_' . $client->key_id . '_secret123';
    $client->secret_hash = hash('sha256', 'secret123');
    $client->save();

    $product = Product::factory()->create(['name' => 'Power Bank']);
    $user = User::factory()->create();

    Question::factory()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'body' => 'Does this model support USB-C fast charging?',
        'status' => 'approved',
        'answered_at' => null,
    ]);

    $response = $this->withHeader('Authorization', 'Bearer ' . $key)
        ->getJson('/api/v1/agent/questions/unanswered');

    $response->assertOk()
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.questions.0.product_name', 'Power Bank')
        ->assertJsonPath('data.questions.0.untrusted.text', 'Does this model support USB-C fast charging?');
});
