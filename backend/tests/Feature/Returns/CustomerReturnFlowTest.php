<?php

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Orders\Payment;
use App\Models\Product;
use App\Models\Returns\ReturnImage;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create();
    $this->otherUser = User::factory()->create();

    $this->product = Product::factory()->create([
        'is_returnable' => true,
        'return_window_days' => 7,
    ]);

    $this->variant = \App\Models\ProductVariant::factory()->create([
        'product_id' => $this->product->id,
    ]);

    $this->order = Order::factory()->create([
        'user_id' => $this->user->id,
        'status' => OrderStatus::Delivered,
        'delivered_at' => now()->subDays(2),
        'grand_total' => 100_000,
        'subtotal' => 90_000,
        'shipping_total' => 10_000,
        'refunded_total' => 0,
    ]);

    $this->orderItem = OrderItem::create([
        'order_id' => $this->order->id,
        'product_id' => $this->product->id,
        'variant_id' => $this->variant->id,
        'sku' => 'TEST-SKU-001',
        'product_name' => 'Test Product Item',
        'quantity' => 2,
        'unit_price' => 45_000,
        'original_unit_price' => 45_000,
        'line_subtotal' => 90_000,
        'line_total' => 90_000,
        'returnable_snapshot' => true,
        'return_window_days_snapshot' => 7,
    ]);

    $this->payment = Payment::factory()->successful()->create([
        'order_id' => $this->order->id,
        'amount' => 100_000,
        'refunded_total' => 0,
    ]);
});

test('customer can view return eligibility for delivered order within window', function () {
    $response = $this->actingAs($this->user)
        ->getJson("/api/v1/orders/{$this->order->number}/returnable");

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'order_number',
                'is_eligible',
                'delivered_at',
                'items' => [
                    '*' => [
                        'order_item_id',
                        'product_name',
                        'quantity',
                        'available_quantity',
                        'is_returnable',
                        'blocker',
                        'window_days',
                        'days_left',
                    ],
                ],
                'reasons',
                'conditions',
            ],
        ]);

    $data = $response->json('data');
    expect($data['is_eligible'])->toBeTrue()
        ->and($data['items'][0]['available_quantity'])->toBe(2)
        ->and($data['items'][0]['is_returnable'])->toBeTrue();
});

test('order not delivered or window expired is marked not eligible', function () {
    // Test not delivered
    $this->order->update([
        'status' => OrderStatus::Processing,
        'delivered_at' => null,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/v1/orders/{$this->order->number}/returnable");

    $response->assertOk();
    expect($response->json('data.is_eligible'))->toBeFalse()
        ->and($response->json('data.blocker.code'))->toBe('order_not_delivered');

    // Test window expired
    $this->order->update([
        'status' => OrderStatus::Delivered,
        'delivered_at' => now()->subDays(10),
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/v1/orders/{$this->order->number}/returnable");

    $response->assertOk();
    expect($response->json('data.is_eligible'))->toBeFalse()
        ->and($response->json('data.items.0.is_returnable'))->toBeFalse()
        ->and($response->json('data.items.0.blocker.code'))->toBe('window_expired');
});

test('order detail includes refund state and return capabilities', function () {
    $response = $this->actingAs($this->user)
        ->getJson("/api/v1/orders/{$this->order->number}");

    $response->assertOk()
        ->assertJsonPath('data.refunded_total', 0)
        ->assertJsonPath('data.refund_state', 'none')
        ->assertJsonPath('data.can_request_return', true);
});

test('customer cannot check return eligibility for another user order', function () {
    $response = $this->actingAs($this->otherUser)
        ->getJson("/api/v1/orders/{$this->order->number}/returnable");

    $response->assertForbidden();
});

test('customer can create a draft return request with valid items and idempotency key', function () {
    $payload = [
        'order_number' => $this->order->number,
        'items' => [
            [
                'order_item_id' => $this->orderItem->id,
                'quantity' => 1,
                'reason' => ReturnReason::Defective->value,
                'condition' => ReturnCondition::OpenedUnused->value,
                'customer_comment' => 'Product does not power on and makes unusual noise.',
            ],
        ],
    ];

    $response = $this->actingAs($this->user)
        ->withHeaders(['Idempotency-Key' => 'test-idemp-12345'])
        ->postJson('/api/v1/returns', $payload);

    $response->assertCreated()
        ->assertJsonStructure([
            'data' => [
                'id',
                'number',
                'order_number',
                'status',
                'items' => [
                    '*' => [
                        'id',
                        'order_item_id',
                        'quantity',
                        'reason',
                        'condition',
                        'customer_comment',
                    ],
                ],
            ],
        ]);

    $returnNumber = $response->json('data.number');
    expect($response->json('data.status'))->toBe(ReturnStatus::Draft->value);

    $this->assertDatabaseHas('return_requests', [
        'number' => $returnNumber,
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Draft->value,
    ]);

    // Resend with same Idempotency-Key -> should return same draft without duplicating
    $response2 = $this->actingAs($this->user)
        ->withHeaders(['Idempotency-Key' => 'test-idemp-12345'])
        ->postJson('/api/v1/returns', $payload);

    $response2->assertOk()
        ->assertJsonPath('data.number', $returnNumber);

    expect(ReturnRequest::where('order_id', $this->order->id)->count())->toBe(1);
});

test('customer cannot request more quantity than purchased or remaining', function () {
    $payload = [
        'order_number' => $this->order->number,
        'items' => [
            [
                'order_item_id' => $this->orderItem->id,
                'quantity' => 5, // Order has only 2
                'reason' => ReturnReason::Defective->value,
                'condition' => ReturnCondition::OpenedUnused->value,
            ],
        ],
    ];

    $response = $this->actingAs($this->user)
        ->postJson('/api/v1/returns', $payload);

    $response->assertStatus(422);
    expect($response->json('errors.0.field'))->toBe('items.0.quantity');
});

test('customer can upload evidence images to draft return request', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Draft,
    ]);

    $file = UploadedFile::fake()->image('defect.jpg', 600, 600)->size(1024);

    $response = $this->actingAs($this->user)
        ->postJson("/api/v1/returns/{$returnRequest->number}/images", [
            'image' => $file,
        ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'data' => [
                'id',
                'url',
                'file_name',
                'mime_type',
                'file_size',
            ],
        ]);

    $this->assertDatabaseHas('return_images', [
        'return_request_id' => $returnRequest->id,
        'mime_type' => 'image/jpeg',
    ]);
});

test('customer submit enforces evidence images when reason requires evidence', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Draft,
    ]);

    ReturnItem::create([
        'return_request_id' => $returnRequest->id,
        'order_item_id' => $this->orderItem->id,
        'quantity' => 1,
        'reason_code' => ReturnReason::Defective,
        'condition' => ReturnCondition::OpenedUnused,
    ]);

    // Submit without image -> fails
    $response = $this->actingAs($this->user)
        ->postJson("/api/v1/returns/{$returnRequest->number}/submit");

    $response->assertStatus(422);
    expect($response->json('errors.0.field'))->toBe('images');

    // Add image
    ReturnImage::create([
        'return_request_id' => $returnRequest->id,
        'path' => 'returns/test.jpg',
        'file_name' => 'test.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
    ]);

    // Submit with image -> succeeds and transitions to requested
    $response2 = $this->actingAs($this->user)
        ->postJson("/api/v1/returns/{$returnRequest->number}/submit");

    $response2->assertOk()
        ->assertJsonPath('data.status', ReturnStatus::Requested->value);

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Requested)
        ->and($returnRequest->requested_at)->not->toBeNull();
});

test('customer can list own returns and get return detail', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Requested,
        'requested_at' => now(),
    ]);

    ReturnItem::create([
        'return_request_id' => $returnRequest->id,
        'order_item_id' => $this->orderItem->id,
        'quantity' => 1,
        'reason_code' => ReturnReason::ChangedMind,
        'condition' => ReturnCondition::Unopened,
    ]);

    // List
    $response = $this->actingAs($this->user)
        ->getJson('/api/v1/returns');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'number',
                    'order_number',
                    'status',
                    'items_count',
                    'created_at',
                ],
            ],
            'meta',
        ])
        ->assertJsonCount(1, 'data');

    // Detail
    $detailResponse = $this->actingAs($this->user)
        ->getJson("/api/v1/returns/{$returnRequest->number}");

    $detailResponse->assertOk()
        ->assertJsonPath('data.number', $returnRequest->number)
        ->assertJsonPath('data.status', ReturnStatus::Requested->value);
});

test('customer can cancel draft or requested return request', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Requested,
        'requested_at' => now(),
    ]);

    $response = $this->actingAs($this->user)
        ->postJson("/api/v1/returns/{$returnRequest->number}/cancel", [
            'reason' => 'Changed my mind.',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.status', ReturnStatus::Cancelled->value);

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Cancelled);
});

test('customer can provide shipment tracking when return is approved', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Approved,
        'requested_at' => now()->subDay(),
        'approved_at' => now(),
    ]);

    $response = $this->actingAs($this->user)
        ->putJson("/api/v1/returns/{$returnRequest->number}/shipment", [
            'carrier' => 'UPS Ground',
            'tracking_code' => '123456789012345678901234',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.return_carrier', 'UPS Ground')
        ->assertJsonPath('data.return_tracking_code', '123456789012345678901234');

    $returnRequest->refresh();
    expect($returnRequest->return_carrier)->toBe('UPS Ground')
        ->and($returnRequest->return_tracking_code)->toBe('123456789012345678901234')
        ->and($returnRequest->customer_shipped_at)->not->toBeNull();
});

test('housekeeping command prune-drafts removes abandoned drafts older than 48 hours', function () {
    // Stale draft (>48h)
    $staleDraft = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Draft,
    ]);
    $staleDraft->created_at = now()->subHours(50);
    $staleDraft->save();

    ReturnImage::create([
        'return_request_id' => $staleDraft->id,
        'path' => 'returns/stale.jpg',
        'file_name' => 'stale.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 500,
    ]);

    // Fresh draft (<48h)
    $freshDraft = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Draft,
    ]);
    $freshDraft->created_at = now()->subHours(20);
    $freshDraft->save();

    // Active submitted return (>48h)
    $activeReturn = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Requested,
    ]);
    $activeReturn->created_at = now()->subHours(50);
    $activeReturn->save();

    $this->artisan('returns:prune-drafts')->assertSuccessful();

    expect(ReturnRequest::find($staleDraft->id))->toBeNull()
        ->and(ReturnRequest::find($freshDraft->id))->not->toBeNull()
        ->and(ReturnRequest::find($activeReturn->id))->not->toBeNull();
});

test('housekeeping command expire-stale cancels approved returns not shipped within 14 days', function () {
    // Approved 15 days ago, customer never entered shipment
    $staleApproved = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Approved,
        'approved_at' => now()->subDays(15),
        'customer_shipped_at' => null,
    ]);

    // Approved 5 days ago
    $freshApproved = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->user->id,
        'status' => ReturnStatus::Approved,
        'approved_at' => now()->subDays(5),
        'customer_shipped_at' => null,
    ]);

    $this->artisan('returns:expire-stale')->assertSuccessful();

    $staleApproved->refresh();
    $freshApproved->refresh();

    expect($staleApproved->status)->toBe(ReturnStatus::Cancelled)
        ->and($freshApproved->status)->toBe(ReturnStatus::Approved);
});
