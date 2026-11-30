<?php

use App\Models\Address;
use App\Models\City;
use App\Models\Messaging\SmsMessage;
use App\Models\Orders\Order;
use App\Models\Orders\Shipment;
use App\Models\Province;
use App\Models\User;
use App\Notifications\OrderPaidNotification;
use App\Notifications\OrderShippedNotification;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('messaging.sms.driver', 'null');
});

describe('Transactional SMS delivery via SmsChannel', function () {
    it('dispatches order_paid SMS to user verified phone', function () {
        $phone = '+15551113355';
        $user = User::factory()->create([
            'verified_phone' => $phone,
            'phone_verified_at' => now(),
        ]);

        $order = Order::factory()->forUser($user)->create([
            'number' => 'ORD-987654',
            'grand_total' => 150000,
        ]);

        $user->notify(new OrderPaidNotification($order));

        $phoneHash = PhoneNumber::parse($phone)->hash((string) config('messaging.hash_key', config('app.key')));

        $sms = SmsMessage::where('recipient_hash', $phoneHash)
            ->where('purpose', 'transactional')
            ->where('template', 'order_paid')
            ->first();

        expect($sms)->not->toBeNull()
            ->and($sms->body)->toContain('ORD-987654');
    });

    it('dispatches order_shipped SMS with carrier and tracking code', function () {
        $phone = '+15552224466';
        $user = User::factory()->create([
            'verified_phone' => $phone,
            'phone_verified_at' => now(),
        ]);

        $order = Order::factory()->forUser($user)->create([
            'number' => 'ORD-123456',
        ]);

        Shipment::create([
            'order_id' => $order->id,
            'tracking_code' => 'TRK-99887766',
            'carrier' => 'UPS Ground',
            'shipped_at' => now(),
        ]);

        $order->load('shipment');

        $user->notify(new OrderShippedNotification($order));

        $phoneHash = PhoneNumber::parse($phone)->hash((string) config('messaging.hash_key', config('app.key')));

        $sms = SmsMessage::where('recipient_hash', $phoneHash)
            ->where('purpose', 'transactional')
            ->where('template', 'order_shipped')
            ->first();

        expect($sms)->not->toBeNull()
            ->and($sms->body)->toContain('ORD-123456')
            ->and($sms->body)->toContain('TRK-99887766');
    });

    it('falls back to order shipping address recipient phone when user has no verified phone', function () {
        $user = User::factory()->create([
            'verified_phone' => null,
            'phone_verified_at' => null,
        ]);

        $province = Province::firstOrCreate(
            ['slug' => 'california'],
            ['name' => 'California', 'sort_order' => 1]
        );

        $city = City::firstOrCreate(
            ['province_id' => $province->id, 'name' => 'San Francisco']
        );

        $recipientPhone = '+15559998877';

        $order = Order::factory()->forUser($user)->create([
            'number' => 'ORD-FB-123',
            'address_recipient_phone' => $recipientPhone,
            'grand_total' => 50000,
        ]);

        $user->notify(new OrderPaidNotification($order));

        $phoneHash = PhoneNumber::parse($recipientPhone)->hash((string) config('messaging.hash_key', config('app.key')));

        $sms = SmsMessage::where('recipient_hash', $phoneHash)
            ->where('purpose', 'transactional')
            ->where('template', 'order_paid')
            ->first();

        expect($sms)->not->toBeNull()
            ->and($sms->body)->toContain('ORD-FB-123');
    });

    it('gracefully skips sending SMS when neither user nor shipping address has a phone', function () {
        $user = User::factory()->create([
            'verified_phone' => null,
            'phone_verified_at' => null,
        ]);

        $order = Order::factory()->forUser($user)->create([
            'number' => 'ORD-NO-PHONE',
            'address_recipient_phone' => '',
        ]);

        $beforeCount = SmsMessage::count();

        // Notification should complete without exception
        $user->notify(new OrderPaidNotification($order));

        expect(SmsMessage::count())->toBe($beforeCount);
    });
});
