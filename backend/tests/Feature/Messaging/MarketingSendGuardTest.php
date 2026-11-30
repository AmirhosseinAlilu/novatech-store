<?php

use App\Models\Messaging\AutomatedMessageLog;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\MessageSuppression;
use App\Models\User;
use App\Services\Messaging\MarketingSendGuard;
use App\Services\Messaging\PhoneNumber;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    SettingService::set('messaging.sms.enabled', true);
    SettingService::set('messaging.sms.daily_cap', 1000);
    Cache::flush();
    Carbon::setTestNow('2026-10-29 12:00:00'); // Midday UTC
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('MarketingSendGuard (6-gate inspection)', function () {
    it('blocks when global kill switch is disabled', function () {
        SettingService::set('messaging.sms.enabled', false);

        $phone = PhoneNumber::parse('+15551112233');
        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone);

        expect($result['can_send'])->toBeFalse()
            ->and($result['reason'])->toBe('kill_switch_disabled');
    });

    it('blocks when daily budget cap is exceeded', function () {
        SettingService::set('messaging.sms.daily_cap', 10);
        $today = Carbon::today()->toDateString();
        Cache::put("sms_count:total:{$today}", 10);

        $phone = PhoneNumber::parse('+15551112233');
        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone);

        expect($result['can_send'])->toBeFalse()
            ->and($result['reason'])->toBe('daily_cap_exceeded');
    });

    it('blocks when recipient is on suppression list', function () {
        $phone = PhoneNumber::parse('+15551112233');
        $secret = config('messaging.hash_key', config('app.key'));
        $recipientHash = $phone->hash($secret);

        MessageSuppression::create([
            'channel' => 'sms',
            'recipient_hash' => $recipientHash,
            'reason' => 'inbound_stop',
        ]);

        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone);

        expect($result['can_send'])->toBeFalse()
            ->and($result['reason'])->toBe('recipient_suppressed');
    });

    it('blocks when marketing consent is missing for marketing messages', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15551112233',
        ]);
        $phone = PhoneNumber::parse('+15551112233');

        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone, $user);

        expect($result['can_send'])->toBeFalse()
            ->and($result['reason'])->toBe('consent_missing');
    });

    it('passes when marketing consent is explicitly granted', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15551112233',
        ]);
        $phone = PhoneNumber::parse('+15551112233');

        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone, $user);

        expect($result['can_send'])->toBeTrue()
            ->and($result['reason'])->toBeNull();
    });

    it('blocks when frequency limit of 7 days is exceeded', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15551112233',
        ]);
        $phone = PhoneNumber::parse('+15551112233');
        $secret = config('messaging.hash_key', config('app.key'));

        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        AutomatedMessageLog::create([
            'user_id' => $user->id,
            'recipient_hash' => $phone->hash($secret),
            'message_type' => 'abandoned_cart',
            'reference_id' => 999,
            'sent_at' => now()->subDays(3),
        ]);

        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone, $user, 7);

        expect($result['can_send'])->toBeFalse()
            ->and($result['reason'])->toBe('frequency_limit_exceeded');
    });

    it('calculates next morning send time when within quiet hours', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15551112233',
        ]);
        $phone = PhoneNumber::parse('+15551112233');

        CommunicationPreference::create([
            'user_id' => $user->id,
            'channel' => 'sms',
            'purpose' => 'marketing',
            'granted' => true,
        ]);

        // 23:00 UTC (quiet hours)
        Carbon::setTestNow(Carbon::parse('2026-10-29 23:00:00', 'UTC'));

        $result = MarketingSendGuard::inspect('sms', 'marketing', $phone, $user);

        expect($result['can_send'])->toBeTrue()
            ->and($result['available_at'])->not->toBeNull();

        $availableUtc = $result['available_at']->copy()->setTimezone('UTC');
        expect($availableUtc->format('H:i'))->toBe('09:05')
            ->and($availableUtc->toDateString())->toBe('2026-10-30');
    });
});
