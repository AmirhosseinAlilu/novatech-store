<?php

namespace Tests\Feature\Invariants;

use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Orders\Order;
use App\Models\User;
use App\Services\Coupons\CouponService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * CF-06, CF-07, CF-08: Time Boundary & Expiration Invariant Tests
 *
 * Invariant: An order is strictly payable before expires_at, and unpayable after expires_at.
 * Invariant: The orders:expire-unpaid command transitions expired orders and releases stock.
 * Invariant: Coupons reject usage before starts_at (coupon_not_started) and after expires_at (coupon_expired).
 */
describe('CF-06 & CF-07: Time Boundary Invariants', function () {
    it('strictly respects the 1-second boundary on order payment window', function () {
        [$user, $order] = placedOrder();

        // 1 second before expiry: payable
        $order->update(['expires_at' => Carbon::now()->addSecond()]);
        expect($order->fresh()->isPayable())->toBeTrue();
        $this->postJson("/api/v1/orders/{$order->number}/pay")->assertOk();

        // Exactly at or 1 second after expiry: unpayable
        $order->update(['expires_at' => Carbon::now()->subSecond()]);
        expect($order->fresh()->isPayable())->toBeFalse();
        $this->postJson("/api/v1/orders/{$order->number}/pay")->assertUnprocessable();
    });

    it('expires overdue orders and releases held stock via artisan command', function () {
        [$user, $order] = placedOrder();
        $variant = $order->items->first()->variant;

        expect($variant->refresh()->reserved)->toBe(1);

        // Make order expired
        $order->update([
            'status' => OrderStatus::AwaitingPayment,
            'expires_at' => Carbon::now()->subMinute(),
        ]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $order->refresh();
        expect($order->status)->toBe(OrderStatus::Cancelled)
            ->and($order->cancellation_reason)->toBe('expired');

        // Reserved stock is released back to available
        expect($variant->refresh()->reserved)->toBe(0);
    });

    it('enforces exact time boundaries on coupon validity', function () {
        $couponService = app(CouponService::class);
        $user = User::factory()->create();

        $now = Carbon::now();
        $coupon = Coupon::create([
            'code' => 'TIMEBOUND',
            'type' => Coupon::TYPE_FIXED,
            'value' => 50_000,
            'starts_at' => $now->copy()->addMinutes(10),
            'expires_at' => $now->copy()->addMinutes(30),
            'is_active' => true,
        ]);

        $lines = [
            ['product_id' => 1, 'category_id' => 1, 'line_total' => 500_000],
        ];

        // 1. Before starts_at
        Carbon::setTestNow($now->copy()->addMinutes(5));
        $resBefore = $couponService->evaluate($coupon, $lines, 500_000, $user);
        expect($resBefore['error'])->toBe(CouponService::ERROR_NOT_STARTED);

        // 2. Active window
        Carbon::setTestNow($now->copy()->addMinutes(15));
        $resActive = $couponService->evaluate($coupon, $lines, 500_000, $user);
        expect($resActive['error'])->toBeNull();

        // 3. After expires_at
        Carbon::setTestNow($now->copy()->addMinutes(31));
        $resAfter = $couponService->evaluate($coupon, $lines, 500_000, $user);
        expect($resAfter['error'])->toBe(CouponService::ERROR_EXPIRED);

        Carbon::setTestNow(); // Reset time
    });
});
