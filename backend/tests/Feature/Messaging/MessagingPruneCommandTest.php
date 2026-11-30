<?php

use App\Models\Messaging\CommunicationConsent;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('prunes expired challenges and old messages while strictly preserving consents and suppressions', function () {
    $user = User::factory()->create();

    // 1. Old challenge (> 7 days) and fresh challenge (< 7 days)
    $oldChallenge = OtpChallenge::create([
        'purpose' => 'auth',
        'phone_hash' => hash('sha256', 'phone:1'),
        'phone_masked' => '+1555***0001',
        'code_hash' => hash('sha256', 'code:1'),
        'expires_at' => Carbon::now()->subDays(8),
        'ip_hash' => hash('sha256', 'ip:1'),
        'created_at' => Carbon::now()->subDays(8),
    ]);

    $freshChallenge = OtpChallenge::create([
        'purpose' => 'auth',
        'phone_hash' => hash('sha256', 'phone:2'),
        'phone_masked' => '+1555***0002',
        'code_hash' => hash('sha256', 'code:2'),
        'expires_at' => Carbon::now()->subMinutes(5),
        'ip_hash' => hash('sha256', 'ip:2'),
        'created_at' => Carbon::now()->subDays(2),
    ]);

    // 2. Old SMS (> 180 days) and fresh SMS (< 180 days)
    $oldSms = SmsMessage::create([
        'purpose' => 'transactional',
        'recipient_hash' => hash('sha256', 'phone:old'),
        'recipient_masked' => '+1555***9999',
        'template' => 'order_paid',
        'status' => 'sent',
        'created_at' => Carbon::now()->subDays(185),
    ]);

    $freshSms = SmsMessage::create([
        'purpose' => 'transactional',
        'recipient_hash' => hash('sha256', 'phone:fresh'),
        'recipient_masked' => '+1555***8888',
        'template' => 'order_paid',
        'status' => 'sent',
        'created_at' => Carbon::now()->subDays(30),
    ]);

    // 3. Old consent and suppression records (> 200 days)
    $consent = CommunicationConsent::create([
        'user_id' => $user->id,
        'channel' => 'sms',
        'purpose' => 'marketing',
        'status' => 'granted',
        'source' => 'registration',
        'text_version' => 'v1',
        'created_at' => Carbon::now()->subDays(300),
    ]);

    $suppression = MessageSuppression::create([
        'channel' => 'sms',
        'recipient_hash' => hash('sha256', 'phone:suppressed'),
        'reason' => 'unsubscribed',
        'created_at' => Carbon::now()->subDays(300),
    ]);

    // Run pruning command
    Artisan::call('messaging:prune');

    // Assertions
    expect(OtpChallenge::find($oldChallenge->id))->toBeNull();
    expect(OtpChallenge::find($freshChallenge->id))->not->toBeNull();

    expect(SmsMessage::find($oldSms->id))->toBeNull();
    expect(SmsMessage::find($freshSms->id))->not->toBeNull();

    // Consents and suppressions are IMMUTABLE and NEVER pruned
    expect(CommunicationConsent::find($consent->id))->not->toBeNull();
    expect(MessageSuppression::find($suppression->id))->not->toBeNull();
});
