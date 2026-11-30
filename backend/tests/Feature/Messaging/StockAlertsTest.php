<?php

use App\Actions\Admin\Inventory\AdjustStock;
use App\Jobs\NotifyStockAlertsJob;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\SmsMessage;
use App\Models\Messaging\StockAlert;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    SettingService::set('messaging.sms.enabled', true);
    SettingService::set('messaging.sms.daily_cap', 1000);
    Carbon::setTestNow('2026-10-29 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('Back-In-Stock Alerts', function () {
    it('allows guest to subscribe to out-of-stock product with valid phone', function () {
        $product = Product::factory()->create();

        $response = $this->postJson('/api/v1/stock-alerts', [
            'product_id' => $product->id,
            'phone' => '+15553456789',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.product_id', $product->id)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('stock_alerts', [
            'product_id' => $product->id,
            'phone' => '+15553456789',
            'status' => 'pending',
        ]);
    });

    it('rejects invalid phone numbers for guest subscription', function () {
        $product = Product::factory()->create();

        $response = $this->postJson('/api/v1/stock-alerts', [
            'product_id' => $product->id,
            'phone' => '12345',
        ]);

        $response->assertUnprocessable();
    });

    it('allows authenticated user with verified phone to subscribe without entering phone', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15559876543',
        ]);
        $product = Product::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/stock-alerts', [
            'product_id' => $product->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.product_id', $product->id);

        $this->assertDatabaseHas('stock_alerts', [
            'user_id' => $user->id,
            'product_id' => $product->id,
            'phone' => '+15559876543',
            'status' => 'pending',
        ]);
    });

    it('returns existing alert idempotently if already registered', function () {
        $product = Product::factory()->create();

        $this->postJson('/api/v1/stock-alerts', [
            'product_id' => $product->id,
            'phone' => '+15553456789',
        ])->assertCreated();

        $response = $this->postJson('/api/v1/stock-alerts', [
            'product_id' => $product->id,
            'phone' => '+15553456789',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.product_id', $product->id);

        expect(StockAlert::where('product_id', $product->id)->count())->toBe(1);
    });

    it('enforces limit of 20 pending alerts per phone', function () {
        $phone = '+15553456789';
        $phoneObj = PhoneNumber::parse($phone);
        $secret = config('messaging.hash_key', config('app.key'));
        $phoneHash = $phoneObj->hash($secret);

        for ($i = 0; $i < 20; $i++) {
            $p = Product::factory()->create();
            StockAlert::create([
                'product_id' => $p->id,
                'phone_hash' => $phoneHash,
                'phone_masked' => $phoneObj->masked(),
                'phone' => $phone,
                'status' => 'pending',
                'expires_at' => now()->addDays(90),
            ]);
        }

        $newProduct = Product::factory()->create();
        $response = $this->postJson('/api/v1/stock-alerts', [
            'product_id' => $newProduct->id,
            'phone' => $phone,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'LIMIT_EXCEEDED');
    });

    it('allows authenticated user to list and cancel their stock alerts', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15559876543',
        ]);
        $product = Product::factory()->create(['name' => 'ASUS Vivobook Laptop']);

        $alert = StockAlert::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'phone_hash' => PhoneNumber::parse($user->verified_phone)->hash(config('messaging.hash_key', config('app.key'))),
            'phone_masked' => PhoneNumber::parse($user->verified_phone)->masked(),
            'phone' => $user->verified_phone,
            'status' => 'pending',
            'expires_at' => now()->addDays(90),
        ]);

        // List alerts
        $listResponse = $this->actingAs($user)->getJson('/api/v1/stock-alerts');

        $listResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $alert->id)
            ->assertJsonPath('data.0.product_name', 'ASUS Vivobook Laptop');

        // Cancel alert
        $deleteResponse = $this->actingAs($user)->deleteJson("/api/v1/stock-alerts/{$alert->id}");
        $deleteResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');

        expect($alert->fresh()->status)->toBe('cancelled');
    });

    it('dispatches NotifyStockAlertsJob on variant restock via AdjustStock', function () {
        Queue::fake();

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'stock' => 0,
        ]);

        $action = new AdjustStock();
        $action->execute($variant, 10, 'Restock delivery', null);

        Queue::assertPushed(NotifyStockAlertsJob::class, function ($job) use ($product, $variant) {
            return $job->productId === $product->id && $job->variantId === $variant->id;
        });
    });

    it('executes NotifyStockAlertsJob and notifies pending subscribers', function () {
        $product = Product::factory()->create(['name' => 'Xiaomi Redmi Note 13']);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'stock' => 5,
        ]);

        $alert = StockAlert::create([
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'phone_hash' => PhoneNumber::parse('+15551112233')->hash(config('messaging.hash_key', config('app.key'))),
            'phone_masked' => PhoneNumber::parse('+15551112233')->masked(),
            'phone' => '+15551112233',
            'status' => 'pending',
            'expires_at' => now()->addDays(90),
        ]);

        $job = new NotifyStockAlertsJob($product->id, $variant->id);
        $job->handle(app(SmsSender::class));

        expect($alert->fresh()->status)->toBe('notified')
            ->and($alert->fresh()->notified_at)->not->toBeNull();

        $this->assertDatabaseHas('automated_message_log', [
            'message_type' => 'stock_alert',
            'reference_id' => $product->id,
        ]);

        $this->assertDatabaseHas('sms_messages', [
            'purpose' => 'stock_alert',
            'template' => 'stock_available',
        ]);
    });

    it('cancels alert and does not send SMS if recipient is suppressed', function () {
        $product = Product::factory()->create(['name' => 'Samsung Galaxy S24']);
        $phone = PhoneNumber::parse('+15559998877');
        $secret = config('messaging.hash_key', config('app.key'));
        $recipientHash = $phone->hash($secret);

        MessageSuppression::create([
            'channel' => 'sms',
            'recipient_hash' => $recipientHash,
            'reason' => 'user_unsubscribe',
        ]);

        $alert = StockAlert::create([
            'product_id' => $product->id,
            'phone_hash' => $recipientHash,
            'phone_masked' => $phone->masked(),
            'phone' => $phone->national(),
            'status' => 'pending',
            'expires_at' => now()->addDays(90),
        ]);

        $job = new NotifyStockAlertsJob($product->id);
        $job->handle(app(SmsSender::class));

        expect($alert->fresh()->status)->toBe('cancelled');

        expect(SmsMessage::where('purpose', 'stock_alert')->count())->toBe(0);
    });
});
