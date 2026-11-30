<?php

namespace App\Services\Messaging;

use App\Models\Messaging\AutomatedMessageLog;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\MessageSuppression;
use App\Models\User;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

final class MarketingSendGuard
{
    /**
     * Check all 6 gates before sending an automated marketing message.
     *
     * @return array{can_send: bool, reason: string|null, available_at: Carbon|null}
     */
    public static function inspect(
        string $channel,
        string $purpose,
        PhoneNumber|string $recipient,
        ?User $user = null,
        int $frequencyDays = 7
    ): array {
        $phone = $recipient instanceof PhoneNumber ? $recipient : PhoneNumber::parse((string) $recipient);
        $secret = (string) config('messaging.hash_key', config('app.key'));
        $recipientHash = $phone ? $phone->hash($secret) : hash_hmac('sha256', "channel:{$channel}", $secret);

        // 1. Global Kill Switch
        $enabled = (bool) SettingService::get('messaging.sms.enabled', true);
        if (! $enabled) {
            return ['can_send' => false, 'reason' => 'kill_switch_disabled', 'available_at' => null];
        }

        // 2. Daily Budget Cap
        $today = Carbon::today()->toDateString();
        $totalSentToday = (int) Cache::get("sms_count:total:{$today}", 0);
        $dailyCap = (int) SettingService::get('messaging.sms.daily_cap', config('messaging.sms.daily_cap', 5000));
        if ($totalSentToday >= $dailyCap) {
            return ['can_send' => false, 'reason' => 'daily_cap_exceeded', 'available_at' => null];
        }

        // 3. Suppression List
        $suppressed = MessageSuppression::where('channel', $channel)
            ->where('recipient_hash', $recipientHash)
            ->exists();
        if ($suppressed) {
            return ['can_send' => false, 'reason' => 'recipient_suppressed', 'available_at' => null];
        }

        // 4. Explicit Marketing Consent
        if ($purpose === 'marketing') {
            $hasConsent = false;
            if ($user) {
                $hasConsent = (bool) CommunicationPreference::where('user_id', $user->id)
                    ->where('channel', $channel)
                    ->where('purpose', 'marketing')
                    ->value('granted');
            }
            if (! $hasConsent) {
                return ['can_send' => false, 'reason' => 'consent_missing', 'available_at' => null];
            }
        }

        // 5. Frequency Limit
        if ($frequencyDays > 0) {
            $recent = AutomatedMessageLog::where('recipient_hash', $recipientHash)
                ->where('sent_at', '>=', now()->subDays($frequencyDays))
                ->exists();
            if ($recent) {
                return ['can_send' => false, 'reason' => 'frequency_limit_exceeded', 'available_at' => null];
            }
        }

        // 6. Quiet Hours (default 21:00-09:00 in configured timezone)
        $tz = (string) config('messaging.quiet_hours.timezone', config('app.display_timezone', 'UTC'));
        $nowTz = Carbon::now($tz);
        $startHour = (int) explode(':', (string) config('messaging.quiet_hours.start', '21:00'))[0];
        $endHour = (int) explode(':', (string) config('messaging.quiet_hours.end', '09:00'))[0];
        $currentHour = (int) $nowTz->format('H');

        $availableAt = null;
        if ($currentHour >= $startHour || $currentHour < $endHour) {
            $target = $nowTz->copy();
            if ($currentHour >= $startHour) {
                $target->addDay();
            }
            $target->setTime($endHour, 5, 0); // 09:05 next morning
            $availableAt = $target->setTimezone('UTC');
        }

        return [
            'can_send' => true,
            'reason' => null,
            'available_at' => $availableAt,
        ];
    }
}
