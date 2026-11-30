<?php

use App\Enums\InspectionResult;
use App\Enums\OrderStatus;
use App\Enums\RestockDisposition;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Models\InventoryTransaction;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Orders\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->support()->create(['is_active' => true]);
    $perms = ['returns.view', 'returns.process', 'returns.refund', 'refunds.view'];
    $ids = collect($perms)->map(fn (string $name) => \App\Models\Permission::firstOrCreate(['name' => $name])->id)->all();
    $this->admin->permissions()->sync($ids);

    $this->unauthorizedAdmin = User::factory()->support()->create(['is_active' => true]);

    $this->customer = User::factory()->create(['is_active' => true]);

    $this->product = Product::factory()->create([
        'is_returnable' => true,
        'return_window_days' => 7,
    ]);

    $this->variant = ProductVariant::factory()->create([
        'product_id' => $this->product->id,
        'stock' => 10,
    ]);

    $this->order = Order::factory()->create([
        'user_id' => $this->customer->id,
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
        'sku' => 'TEST-SKU-ADMIN',
        'product_name' => 'Admin Test Product',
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

test('admin with returns.view can list returns with counts and filters', function () {
    ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Requested,
        'requested_at' => now(),
    ]);

    $response = $this->actingAs($this->admin, 'web')
        ->getJson('/api/v1/admin/returns');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'number',
                    'order_number',
                    'customer_name',
                    'status',
                    'status_label',
                    'created_at',
                ],
            ],
            'meta' => [
                'counts' => [
                    'all',
                    'requested',
                    'approved',
                    'received',
                    'refund_pending',
                    'completed',
                    'rejected',
                    'cancelled',
                ],
            ],
        ]);

    expect($response->json('meta.counts.requested'))->toBe(1);
});

test('admin without returns.view gets 403 forbidden', function () {
    $response = $this->actingAs($this->unauthorizedAdmin, 'web')
        ->getJson('/api/v1/admin/returns');

    $response->assertForbidden();
});

test('admin can view return detail with customer high return rate indicator and allowed actions', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Requested,
        'requested_at' => now(),
    ]);

    ReturnItem::create([
        'return_request_id' => $returnRequest->id,
        'order_item_id' => $this->orderItem->id,
        'quantity' => 1,
        'reason_code' => ReturnReason::Defective,
        'condition' => ReturnCondition::OpenedUnused,
    ]);

    $response = $this->actingAs($this->admin, 'web')
        ->getJson("/api/v1/admin/returns/{$returnRequest->number}");

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id',
                'number',
                'order',
                'customer' => [
                    'id',
                    'name',
                    'phone',
                    'is_high_return_rate',
                    'return_rate_percentage',
                ],
                'items',
                'allowed_actions',
            ],
        ]);

    $actions = $response->json('data.allowed_actions');
    expect($actions)->toContain('approve')
        ->and($actions)->toContain('reject');
});

test('admin can approve requested return request', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Requested,
        'requested_at' => now(),
    ]);

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$returnRequest->number}/approve", [
            'note' => 'Approved. Please ship the item back to our warehouse.',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.status', ReturnStatus::Approved->value);

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Approved)
        ->and($returnRequest->approved_at)->not->toBeNull();
});

test('admin can reject return request with reason code and note', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Requested,
        'requested_at' => now(),
    ]);

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$returnRequest->number}/reject", [
            'rejection_reason_code' => 'policy_violation',
            'note' => 'Item is missing its manufacturer warranty seal.',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.status', ReturnStatus::Rejected->value);

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Rejected)
        ->and($returnRequest->rejection_reason_code)->toBe('policy_violation');
});

test('admin can mark return as received', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Approved,
        'approved_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$returnRequest->number}/mark-received", [
            'note' => 'Parcel received and forwarded to technical inspection.',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.status', ReturnStatus::Received->value);

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Received)
        ->and($returnRequest->received_at)->not->toBeNull();
});

test('admin refund preview calculates breakdown without database writes', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Received,
        'received_at' => now(),
    ]);

    $returnItem = ReturnItem::create([
        'return_request_id' => $returnRequest->id,
        'order_item_id' => $this->orderItem->id,
        'quantity' => 2,
        'reason_code' => ReturnReason::Defective,
        'condition' => ReturnCondition::OpenedUnused,
    ]);

    $payload = [
        'items' => [
            [
                'return_item_id' => $returnItem->id,
                'quantity_accepted' => 2,
                'deduction_amount' => 5_000,
                'deduction_reason_code' => 'missing_accessories',
            ],
        ],
        'refund_shipping' => true,
    ];

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$returnRequest->number}/refund-preview", $payload);

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'lines_gross_refund',
                'lines_deduction_total',
                'lines_net_refund',
                'shipping_refund',
                'total_refund',
                'remaining_refundable',
                'exceeds_remaining',
            ],
        ]);

    $data = $response->json('data');
    expect($data['lines_gross_refund'])->toBe(90_000)
        ->and($data['lines_deduction_total'])->toBe(5_000)
        ->and($data['lines_net_refund'])->toBe(85_000)
        ->and($data['shipping_refund'])->toBe(10_000)
        ->and($data['total_refund'])->toBe(95_000)
        ->and($data['exceeds_remaining'])->toBeFalse();

    // Verify no DB changes occurred
    $returnItem->refresh();
    expect($returnItem->quantity_accepted)->toBeNull();
});

test('admin can inspect return items, restock inventory and reserve refund', function () {
    $initialStock = $this->variant->stock;

    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Received,
        'received_at' => now(),
    ]);

    $returnItem = ReturnItem::create([
        'return_request_id' => $returnRequest->id,
        'order_item_id' => $this->orderItem->id,
        'quantity' => 2,
        'reason_code' => ReturnReason::Defective,
        'condition' => ReturnCondition::OpenedUnused,
    ]);

    $payload = [
        'items' => [
            [
                'return_item_id' => $returnItem->id,
                'quantity_received' => 2,
                'quantity_accepted' => 2,
                'inspection_result' => InspectionResult::Accepted->value,
                'restock_disposition' => RestockDisposition::Restock->value,
                'deduction_amount' => 0,
                'note' => 'Item approved and returned to sellable stock.',
            ],
        ],
        'refund_shipping' => true,
    ];

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$returnRequest->number}/inspect", $payload);

    $response->assertOk()
        ->assertJsonPath('data.status', ReturnStatus::RefundPending->value);

    $returnRequest->refresh();
    $returnItem->refresh();
    $this->variant->refresh();

    expect($returnRequest->status)->toBe(ReturnStatus::RefundPending)
        ->and($returnRequest->inspected_at)->not->toBeNull()
        ->and($returnItem->quantity_accepted)->toBe(2)
        ->and($returnItem->inspection_result)->toBe(InspectionResult::Accepted)
        ->and($returnItem->restock_disposition)->toBe(RestockDisposition::Restock)
        ->and($this->variant->stock)->toBe($initialStock + 2);

    // Verify inventory transaction created with return_item_id
    $this->assertDatabaseHas('inventory_transactions', [
        'variant_id' => $this->variant->id,
        'return_item_id' => $returnItem->id,
        'quantity' => 2,
    ]);

    // Verify refund reserved in refunds table
    $this->assertDatabaseHas('refunds', [
        'return_request_id' => $returnRequest->id,
        'order_id' => $this->order->id,
        'amount' => 100_000, // 90k + 10k shipping
    ]);
});

test('admin can add staff note to return request', function () {
    $returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::Requested,
    ]);

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$returnRequest->number}/admin-note", [
            'note' => 'Internal note: Customer contacted support and confirmed shipment.',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.admin_note', 'Internal note: Customer contacted support and confirmed shipment.');

    $returnRequest->refresh();
    expect($returnRequest->admin_note)->toBe('Internal note: Customer contacted support and confirmed shipment.');
});
