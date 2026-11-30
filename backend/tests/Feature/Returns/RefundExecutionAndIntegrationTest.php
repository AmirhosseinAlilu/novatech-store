<?php

use App\Contracts\PaymentGatewayInterface;
use App\Enums\InspectionResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RefundType;
use App\Enums\RestockDisposition;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Events\Returns\RefundCompleted;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Orders\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Returns\Refund;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Models\User;
use App\Notifications\Returns\RefundCompletedNotification;
use App\Services\Admin\DashboardSummaryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->support()->create(['is_active' => true]);
    $perms = ['returns.view', 'returns.process', 'returns.refund', 'refunds.view'];
    $ids = collect($perms)->map(fn (string $name) => \App\Models\Permission::firstOrCreate(['name' => $name])->id)->all();
    $this->admin->permissions()->sync($ids);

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
        'paid_at' => now()->subDays(3),
    ]);

    $this->orderItem = OrderItem::create([
        'order_id' => $this->order->id,
        'product_id' => $this->product->id,
        'variant_id' => $this->variant->id,
        'sku' => 'TEST-SKU-REFUND',
        'product_name' => 'Refund Test Product',
        'quantity' => 2,
        'unit_price' => 45_000,
        'original_unit_price' => 45_000,
        'line_subtotal' => 90_000,
        'line_total' => 90_000,
        'returnable_snapshot' => true,
        'return_window_days_snapshot' => 7,
    ]);

    $this->payment = Payment::factory()->create([
        'order_id' => $this->order->id,
        'gateway' => 'mock',
        'status' => PaymentStatus::Successful,
        'amount' => 100_000,
        'refunded_total' => 0,
    ]);

    $this->returnRequest = ReturnRequest::create([
        'order_id' => $this->order->id,
        'user_id' => $this->customer->id,
        'status' => ReturnStatus::RefundPending,
        'customer_note' => 'Faulty items',
    ]);

    $this->returnItem = ReturnItem::create([
        'return_request_id' => $this->returnRequest->id,
        'order_item_id' => $this->orderItem->id,
        'quantity' => 1,
        'quantity_received' => 1,
        'quantity_accepted' => 1,
        'reason_code' => ReturnReason::Defective,
        'condition' => ReturnCondition::OpenedUnused,
        'inspection_result' => InspectionResult::Accepted,
        'restock_disposition' => RestockDisposition::Restock,
        'gross_amount' => 45_000,
        'deduction_amount' => 0,
        'net_amount' => 45_000,
    ]);

    $this->refund = Refund::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'order_id' => $this->order->id,
        'payment_id' => $this->payment->id,
        'return_request_id' => $this->returnRequest->id,
        'type' => RefundType::Return,
        'amount' => 45_000,
        'status' => RefundStatus::Pending,
        'method' => 'gateway',
        'requested_by' => $this->admin->id,
    ]);
});

test('admin can execute gateway refund for a return in refund_pending', function () {
    Event::fake([RefundCompleted::class]);
    Notification::fake();

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$this->returnRequest->number}/refund/execute");

    $response->assertOk();

    $this->refund->refresh();
    expect($this->refund->status)->toBe(RefundStatus::Succeeded)
        ->and($this->refund->gateway_reference)->not->toBeNull()
        ->and($this->refund->succeeded_at)->not->toBeNull();

    $this->returnRequest->refresh();
    expect($this->returnRequest->status)->toBe(ReturnStatus::Completed)
        ->and($this->returnRequest->completed_at)->not->toBeNull();

    $this->order->refresh();
    expect((int) $this->order->refunded_total)->toBe(45_000);

    Event::assertDispatched(RefundCompleted::class);
    Notification::assertSentTo($this->customer, RefundCompletedNotification::class);
});

test('payment gateway without automated refund routes to manual_pending', function () {
    $this->payment->update(['gateway' => 'zarinpal']);

    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/returns/{$this->returnRequest->number}/refund/execute");

    $response->assertOk();

    $this->refund->refresh();
    expect($this->refund->status)->toBe(RefundStatus::ManualPending)
        ->and($this->refund->method)->toBe('manual');
});

test('admin can complete manual refund with external reference but rejects card number and IBAN', function () {
    $this->refund->update([
        'status' => RefundStatus::ManualPending,
        'method' => 'manual',
    ]);

    // Reject 16-digit debit card number
    $badCard = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/refunds/{$this->refund->id}/complete-manual", [
            'external_reference' => '6037991812345678',
        ]);
    expect($badCard->status())->toBe(422)
        ->and($badCard->json('errors.0.field'))->toBe('external_reference');

    // Reject Iranian IBAN
    $badIban = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/refunds/{$this->refund->id}/complete-manual", [
            'external_reference' => 'IR120120000000001234567890',
        ]);
    expect($badIban->status())->toBe(422)
        ->and($badIban->json('errors.0.field'))->toBe('external_reference');

    // Accept valid bank transfer reference
    $valid = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/refunds/{$this->refund->id}/complete-manual", [
            'external_reference' => 'BANK-TRF-982143',
        ]);
    $valid->assertOk();

    $this->refund->refresh();
    expect($this->refund->status)->toBe(RefundStatus::Succeeded)
        ->and($this->refund->external_reference)->toBe('BANK-TRF-982143')
        ->and($this->refund->completed_by)->toBe($this->admin->id);

    $this->returnRequest->refresh();
    expect($this->returnRequest->status)->toBe(ReturnStatus::Completed);
});

test('admin can retry failed refund and cancel pending refund', function () {
    $this->refund->update(['status' => RefundStatus::Failed]);

    $retry = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/refunds/{$this->refund->id}/retry");
    $retry->assertOk();

    $this->refund->refresh();
    expect($this->refund->status)->toBe(RefundStatus::Succeeded);

    // Create another pending refund to test cancellation
    $pendingRefund = Refund::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'order_id' => $this->order->id,
        'payment_id' => $this->payment->id,
        'type' => RefundType::Goodwill,
        'amount' => 5_000,
        'status' => RefundStatus::Pending,
        'requested_by' => $this->admin->id,
    ]);

    $cancel = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/refunds/{$pendingRefund->id}/cancel", [
            'reason' => 'Customer withdrew request',
        ]);
    $cancel->assertOk();

    $pendingRefund->refresh();
    expect($pendingRefund->status)->toBe(RefundStatus::Cancelled);
});

test('admin can issue goodwill refund within remaining refundable cap', function () {
    // Goodwill refund for 20,000
    $response = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/orders/{$this->order->number}/goodwill-refunds", [
            'amount' => 20_000,
            'reason' => 'Delay compensation',
            'note' => 'Approved by supervisor',
            'is_manual' => false,
        ]);

    $response->assertStatus(201);

    // Try exceeding remaining cap (remaining is 100_000 - 45_000 - 20_000 = 35_000)
    $excess = $this->actingAs($this->admin, 'web')
        ->postJson("/api/v1/admin/orders/{$this->order->number}/goodwill-refunds", [
            'amount' => 50_000,
            'reason' => 'Too high',
        ]);

    expect($excess->status())->toBe(422)
        ->and($excess->json('errors.0.field'))->toBe('amount');
});

test('customer can view return receipt for their completed return', function () {
    $this->refund->update([
        'status' => RefundStatus::Succeeded,
        'gateway_reference' => 'mock-receipt-ref-123',
        'succeeded_at' => now(),
    ]);
    $this->returnRequest->update([
        'status' => ReturnStatus::Completed,
        'completed_at' => now(),
    ]);

    $res = $this->actingAs($this->customer)
        ->getJson("/api/v1/returns/{$this->returnRequest->number}/receipt");

    $res->assertOk()
        ->assertJsonPath('data.return_number', $this->returnRequest->number)
        ->assertJsonPath('data.total_refunded', 45_000)
        ->assertJsonPath('data.items.0.net_amount', 45_000);

    // Non-owner gets 403
    $otherUser = User::factory()->create();
    $this->actingAs($otherUser)
        ->getJson("/api/v1/returns/{$this->returnRequest->number}/receipt")
        ->assertStatus(403);
});

test('dashboard summary accurately deducts succeeded refunds from net revenue', function () {
    $this->refund->update([
        'status' => RefundStatus::Succeeded,
        'succeeded_at' => now(),
    ]);

    $summaryService = app(DashboardSummaryService::class);
    $from = Carbon::now()->subDays(5)->startOfDay();
    $to = Carbon::now()->endOfDay();

    $summary = $summaryService->summary($from, $to);

    expect($summary)->toHaveKey('net_revenue')
        ->and($summary['refunded_total'])->toBeGreaterThanOrEqual(45_000)
        ->and($summary['net_revenue'])->toBe(max(0, $summary['revenue'] - $summary['refunded_total']));
});
