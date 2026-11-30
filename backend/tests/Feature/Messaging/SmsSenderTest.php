<?php

use App\Jobs\SendSmsJob;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\SmsMessage;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    SettingService::set('messaging.sms.enabled', true);
    Cache::flush();
});

it('dispatches transactional SMS and queues SendSmsJob', function () {
    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'transactional',
        recipient: '+15551234567',
        template: 'order_paid',
        params: ['number' => 'ORD-101'],
        options: ['dedupe_key' => 'order_paid_101']
    );

    expect($msg)->toBeInstanceOf(SmsMessage::class);
    expect($msg->status)->toBe('queued');
    expect($msg->recipient_masked)->toBe('+1555***4567');
    expect($msg->dedupe_key)->toBe('order_paid_101');

    Queue::assertPushed(SendSmsJob::class, fn ($job) => $job->smsMessageId === $msg->id);
});

it('respects kill switch and records skipped_disabled without queueing job', function () {
    SettingService::set('messaging.sms.enabled', false);

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'transactional',
        recipient: '+15551234567',
        template: 'order_paid',
        params: ['number' => 'ORD-102']
    );

    expect($msg->status)->toBe('skipped_disabled');
    Queue::assertNotPushed(SendSmsJob::class);
});

it('enforces total daily SMS budget cap', function () {
    $today = Carbon::today()->toDateString();
    Cache::put("sms_count:total:{$today}", 5000); // at cap

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'transactional',
        recipient: '+15551234567',
        template: 'order_paid',
        params: ['number' => 'ORD-103']
    );

    expect($msg->status)->toBe('skipped_budget');
    Queue::assertNotPushed(SendSmsJob::class);
});

it('enforces OTP daily budget cap', function () {
    $today = Carbon::today()->toDateString();
    Cache::put("sms_count:otp:{$today}", 3000); // at OTP cap

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'otp',
        recipient: '+15551234567',
        template: 'auth_otp',
        params: ['code' => '998877']
    );

    expect($msg->status)->toBe('skipped_budget');
    Queue::assertNotPushed(SendSmsJob::class);
});

it('checks suppression list for marketing and stock alerts', function () {
    $phone = PhoneNumber::parse('+15551234567');
    $secret = (string) config('messaging.hash_key', config('app.key'));
    $phoneHash = $phone->hash($secret);

    MessageSuppression::create([
        'channel' => 'sms',
        'recipient_hash' => $phoneHash,
        'reason' => 'unsubscribed',
    ]);

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'marketing',
        recipient: $phone,
        template: 'abandoned_cart',
        params: ['name' => 'Customer', 'url' => 'https://shop.example.com/cart']
    );

    expect($msg->status)->toBe('suppressed');
    Queue::assertNotPushed(SendSmsJob::class);
});

it('suppresses marketing SMS when user has not granted marketing consent', function () {
    $user = User::factory()->create();

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'marketing',
        recipient: '+15551234567',
        template: 'abandoned_cart',
        params: ['name' => 'Alex', 'url' => 'https://shop.example.com/cart'],
        options: ['user_id' => $user->id]
    );

    expect($msg->status)->toBe('suppressed');
    Queue::assertNotPushed(SendSmsJob::class);
});

it('allows marketing SMS when user has explicitly granted marketing consent', function () {
    $user = User::factory()->create();

    CommunicationPreference::create([
        'user_id' => $user->id,
        'channel' => 'sms',
        'purpose' => 'marketing',
        'granted' => true,
    ]);

    // Force non-quiet hour for test: 14:00 UTC
    Carbon::setTestNow(Carbon::parse('2026-10-29 14:00:00', 'UTC'));

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'marketing',
        recipient: '+15551234567',
        template: 'abandoned_cart',
        params: ['name' => 'Alex', 'url' => 'https://shop.example.com/cart'],
        options: ['user_id' => $user->id]
    );

    expect($msg->status)->toBe('queued');
    Queue::assertPushed(SendSmsJob::class);
});

it('reschedules marketing SMS during quiet hours (21:00-09:00 UTC)', function () {
    $user = User::factory()->create();

    CommunicationPreference::create([
        'user_id' => $user->id,
        'channel' => 'sms',
        'purpose' => 'marketing',
        'granted' => true,
    ]);

    // Set time to 23:30 UTC (quiet hours)
    Carbon::setTestNow(Carbon::parse('2026-10-29 23:30:00', 'UTC'));

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'marketing',
        recipient: '+15551234567',
        template: 'abandoned_cart',
        params: ['name' => 'Alex', 'url' => 'https://shop.example.com/cart'],
        options: ['user_id' => $user->id]
    );

    expect($msg->status)->toBe('queued');
    expect($msg->available_at)->not->toBeNull();
    // Next available morning at 09:05 UTC
    expect($msg->available_at->setTimezone('UTC')->format('H:i'))->toBe('09:05');
});

it('never stores plaintext OTP body in database unless store_plaintext is enabled', function () {
    config()->set('messaging.otp.store_plaintext', false);

    $sender = app(SmsSender::class);

    $msg = $sender->dispatch(
        purpose: 'otp',
        recipient: '+15551234567',
        template: 'auth_otp',
        params: ['code' => '543210']
    );

    expect($msg->body)->toBeNull();
});

it('is idempotent when dedupe_key is provided', function () {
    $sender = app(SmsSender::class);

    $msg1 = $sender->dispatch(
        purpose: 'transactional',
        recipient: '+15551234567',
        template: 'order_paid',
        params: ['number' => 'ORD-DEDUPE'],
        options: ['dedupe_key' => 'order_paid_dedupe_1']
    );

    $msg2 = $sender->dispatch(
        purpose: 'transactional',
        recipient: '+15551234567',
        template: 'order_paid',
        params: ['number' => 'ORD-DEDUPE'],
        options: ['dedupe_key' => 'order_paid_dedupe_1']
    );

    expect($msg1->id)->toBe($msg2->id);
    Queue::assertPushed(SendSmsJob::class, 1);
});
