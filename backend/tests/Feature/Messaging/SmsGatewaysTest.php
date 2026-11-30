<?php

use App\Jobs\SendSmsJob;
use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use App\Services\Alerts\AlertNotifier;
use App\Services\Messaging\Gateways\KavenegarSmsGateway;
use App\Services\Messaging\Gateways\LogSmsGateway;
use App\Services\Messaging\Gateways\NullSmsGateway;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('executes LogSmsGateway and marks message sent', function () {
    $msg = SmsMessage::create([
        'purpose' => 'transactional',
        'recipient_hash' => hash('sha256', 'phone:+15551234567'),
        'recipient_masked' => '+1555***4567',
        'template' => 'order_paid',
        'status' => 'queued',
        'params_meta' => ['raw_receptor' => '+15551234567', 'number' => 'ORD-101'],
    ]);

    config()->set('messaging.sms.driver', 'log');

    $job = new SendSmsJob($msg->id);
    $job->handle(app(AlertNotifier::class));

    $msg->refresh();
    expect($msg->status)->toBe('sent');
    expect($msg->provider)->toBe('log');
    expect($msg->provider_message_id)->toStartWith('log_');
    expect($msg->sent_at)->not->toBeNull();
});

it('executes NullSmsGateway and marks message sent', function () {
    $msg = SmsMessage::create([
        'purpose' => 'transactional',
        'recipient_hash' => hash('sha256', 'phone:+15551234567'),
        'recipient_masked' => '+1555***4567',
        'template' => 'order_paid',
        'status' => 'queued',
        'params_meta' => ['raw_receptor' => '+15551234567'],
    ]);

    config()->set('messaging.sms.driver', 'null');

    $job = new SendSmsJob($msg->id);
    $job->handle(app(AlertNotifier::class));

    $msg->refresh();
    expect($msg->status)->toBe('sent');
    expect($msg->provider)->toBe('null');
    expect($msg->provider_message_id)->toStartWith('null_');
});

it('executes KavenegarSmsGateway verify lookup with Http::fake', function () {
    Http::fake([
        'https://api.kavenegar.com/v1/*/verify/lookup.json' => Http::response([
            'return' => [
                'status' => 200,
                'message' => 'Verified',
            ],
            'entries' => [
                [
                    'messageid' => 987654321,
                    'cost' => 150,
                ],
            ],
        ], 200),
    ]);

    config()->set('messaging.sms.driver', 'kavenegar');
    config()->set('messaging.kavenegar.api_key', 'test_kavenegar_secret_key_123');
    config()->set('messaging.kavenegar.templates.auth_otp', 'verify-otp');

    $msg = SmsMessage::create([
        'purpose' => 'otp',
        'recipient_hash' => hash('sha256', 'phone:+15551234567'),
        'recipient_masked' => '+1555***4567',
        'template' => 'auth_otp',
        'status' => 'queued',
        'params_meta' => [
            'raw_receptor' => '+15551234567',
            'code' => '654321',
        ],
    ]);

    $job = new SendSmsJob($msg->id);
    $job->handle(app(AlertNotifier::class));

    $msg->refresh();
    expect($msg->status)->toBe('sent');
    expect($msg->provider)->toBe('kavenegar');
    expect($msg->provider_message_id)->toBe('987654321');
    expect($msg->cost)->toBe(150);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'verify/lookup.json') &&
            $request['receptor'] === '+15551234567' &&
            $request['token'] === '654321' &&
            $request['template'] === 'verify-otp';
    });
});

it('redacts Kavenegar API key when provider returns an error', function () {
    $apiKey = 'super_secret_kavenegar_key_xyz';

    Http::fake([
        'https://api.kavenegar.com/v1/*' => Http::response([
            'return' => [
                'status' => 411,
                'message' => 'Insufficient account balance',
            ],
        ], 200),
    ]);

    config()->set('messaging.sms.driver', 'kavenegar');
    config()->set('messaging.kavenegar.api_key', $apiKey);

    $msg = SmsMessage::create([
        'purpose' => 'transactional',
        'recipient_hash' => hash('sha256', 'phone:+15551234567'),
        'recipient_masked' => '+1555***4567',
        'template' => 'order_paid',
        'status' => 'queued',
        'params_meta' => ['raw_receptor' => '+15551234567'],
    ]);

    $job = new SendSmsJob($msg->id);
    $job->handle(app(AlertNotifier::class));

    $msg->refresh();
    expect($msg->status)->toBe('failed');
    expect($msg->error)->toContain('411');
    expect($msg->error)->not->toContain($apiKey);
});

it('fails delivery if OTP challenge has already expired', function () {
    $challenge = OtpChallenge::create([
        'purpose' => 'auth',
        'phone_hash' => hash('sha256', 'phone:+15551234567'),
        'phone_masked' => '+1555***4567',
        'code_hash' => hash('sha256', 'dummy_hash'),
        'expires_at' => Carbon::now()->subMinutes(5), // expired
        'ip_hash' => hash('sha256', '127.0.0.1'),
    ]);

    $msg = SmsMessage::create([
        'purpose' => 'otp',
        'recipient_hash' => $challenge->phone_hash,
        'recipient_masked' => $challenge->phone_masked,
        'template' => 'auth_otp',
        'status' => 'queued',
        'params_meta' => [
            'raw_receptor' => '+15551234567',
            'challenge_id' => $challenge->id,
        ],
    ]);

    $job = new SendSmsJob($msg->id);
    $job->handle(app(AlertNotifier::class));

    $msg->refresh();
    expect($msg->status)->toBe('failed');
    expect($msg->error)->toContain('expired');
});
