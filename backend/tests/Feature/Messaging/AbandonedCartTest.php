<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Messaging\AutomatedMessageLog;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\SmsMessage;
use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    SettingService::set('messaging.sms.enabled', true);
    SettingService::set('messaging.sms.daily_cap', 1000);
    // 14:00 UTC (outside quiet hours)
    Carbon::setTestNow(Carbon::parse('2026-10-29 14:00:00', 'UTC'));
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('Abandoned Cart Recovery Messages', function () {
    it('dispatches abandoned cart reminder when all criteria are met', function () {
        $user = User::factory()->create([
            'name' => 'Sarah Jenkins',
            'verified_phone' => '+15551234567',
        ]);

        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'stock' => 10,
        ]);

        // Cart last updated 36 hours ago (within 24-72h window)
        $cart = Cart::create([
            'user_id' => $user->id,
            'last_activity_at' => now()->subHours(36),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price_at_add' => 9900,
        ]);

        $this->artisan('messages:abandoned-cart')
            ->assertSuccessful();

        $this->assertDatabaseHas('sms_messages', [
            'purpose' => 'marketing',
            'template' => 'abandoned_cart',
            'user_id' => $user->id,
        ]);

        $this->assertDatabaseHas('automated_message_log', [
            'user_id' => $user->id,
            'message_type' => 'abandoned_cart',
            'reference_id' => $cart->id,
        ]);
    });

    it('simulates without sending in dry-run mode', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15551234567',
        ]);

        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'stock' => 10,
        ]);

        $cart = Cart::create([
            'user_id' => $user->id,
            'last_activity_at' => now()->subHours(30),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price_at_add' => 5000,
        ]);

        $this->artisan('messages:abandoned-cart --dry-run')
            ->expectsOutputToContain('[DRY RUN] Would send abandoned cart reminder')
            ->assertSuccessful();

        expect(SmsMessage::where('purpose', 'marketing')->count())->toBe(0);
        expect(AutomatedMessageLog::count())->toBe(0);
    });

    it('skips carts updated less than 24 hours ago', function () {
        $user = User::factory()->create(['verified_phone' => '+15551234567']);
        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'stock' => 5]);

        $cart = Cart::create([
            'user_id' => $user->id,
            'last_activity_at' => now()->subHours(12),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price_at_add' => 5000,
        ]);

        $this->artisan('messages:abandoned-cart')->assertSuccessful();

        expect(SmsMessage::where('purpose', 'marketing')->count())->toBe(0);
    });

    it('skips users without explicit marketing consent', function () {
        $user = User::factory()->create(['verified_phone' => '+15551234567']);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'stock' => 5]);

        $cart = Cart::create([
            'user_id' => $user->id,
            'last_activity_at' => now()->subHours(30),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price_at_add' => 5000,
        ]);

        $this->artisan('messages:abandoned-cart')->assertSuccessful();

        expect(SmsMessage::where('purpose', 'marketing')->count())->toBe(0);
    });

    it('skips users who placed an order since the cart was updated', function () {
        $user = User::factory()->create(['verified_phone' => '+15551234567']);
        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'stock' => 5]);

        $cart = Cart::create([
            'user_id' => $user->id,
            'last_activity_at' => now()->subHours(40),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price_at_add' => 5000,
        ]);

        // User placed an order 10 hours ago
        $order = Order::factory()->forUser($user)->create([
            'number' => 'ORD-12345',
            'status' => 'paid',
        ]);
        $order->created_at = now()->subHours(10);
        $order->updated_at = now()->subHours(10);
        $order->saveQuietly();

        $this->artisan('messages:abandoned-cart')->assertSuccessful();

        expect(SmsMessage::where('purpose', 'marketing')->count())->toBe(0);
    });

    it('enforces 7-day frequency limit for automated messages', function () {
        $user = User::factory()->create(['verified_phone' => '+15551234567']);
        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'stock' => 5]);

        $cart = Cart::create([
            'user_id' => $user->id,
            'last_activity_at' => now()->subHours(30),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'price_at_add' => 5000,
        ]);

        // Previous message sent 2 days ago
        $phone = PhoneNumber::parse($user->verified_phone);
        AutomatedMessageLog::create([
            'user_id' => $user->id,
            'recipient_hash' => $phone->hash(config('messaging.hash_key', config('app.key'))),
            'message_type' => 'abandoned_cart',
            'reference_id' => 123,
            'sent_at' => now()->subDays(2),
        ]);

        $this->artisan('messages:abandoned-cart')->assertSuccessful();

        expect(SmsMessage::where('purpose', 'marketing')->count())->toBe(0);
    });
});
