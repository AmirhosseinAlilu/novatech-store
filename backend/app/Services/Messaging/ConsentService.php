<?php

namespace App\Services\Messaging;

use App\Models\Messaging\CommunicationConsent;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\MessageSuppression;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class ConsentService
{
    /**
     * Record an append-only consent action, update user preferences,
     * manage suppression list, and log security audit.
     */
    public static function record(
        string $channel,
        string $purpose,
        bool $granted,
        string $source,
        ?User $user = null,
        ?string $recipient = null,
        ?string $ip = null,
        ?string $userAgent = null,
        ?string $recipientHash = null
    ): CommunicationConsent {
        // Resolve user if not explicitly passed
        if (! $user && $recipient) {
            if ($channel === 'sms') {
                $phone = PhoneNumber::parse($recipient);
                if ($phone) {
                    $user = User::whereIn('verified_phone', [$phone->e164(), $phone->national()])->first();
                }
            } else {
                $email = Str::lower(trim($recipient));
                $user = User::where('email', $email)->first();
            }
        }

        // Determine recipient hash
        $secret = (string) config('messaging.hash_key', config('app.key'));

        $userPhone = ($user && isset($user->verified_phone)) ? $user->verified_phone : null;
        $userEmail = ($user && isset($user->email)) ? $user->email : null;

        if (! $recipientHash) {
            if ($channel === 'sms') {
                $phone = PhoneNumber::parse($recipient ?? $userPhone);
                $recipientHash = $phone?->hash($secret);
            } else {
                $email = Str::lower(trim((string) ($recipient ?? $userEmail ?? '')));
                if ($email !== '') {
                    $recipientHash = hash_hmac('sha256', "email:{$email}", $secret);
                }
            }
        }

        $ipHash = $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
        $uaHash = $userAgent ? hash_hmac('sha256', $userAgent, (string) config('app.key')) : null;

        // 1. Immutable ledger insert
        $consent = CommunicationConsent::create([
            'user_id' => $user?->id,
            'channel' => $channel,
            'purpose' => $purpose,
            'status' => $granted ? 'granted' : 'revoked',
            'source' => $source,
            'text_version' => 'v1',
            'ip_hash' => $ipHash,
            'ua_hash' => $uaHash,
            'created_at' => now(),
        ]);

        // 2. Upsert current preference state if user exists
        if ($user) {
            CommunicationPreference::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'channel' => $channel,
                    'purpose' => $purpose,
                ],
                [
                    'granted' => $granted,
                    'updated_at' => now(),
                ]
            );
        }

        // 3. Manage suppression list
        if ($recipientHash) {
            if (! $granted) {
                MessageSuppression::updateOrCreate(
                    [
                        'channel' => $channel,
                        'recipient_hash' => $recipientHash,
                    ],
                    [
                        'reason' => in_array($source, ['sms_stop', 'inbound_sms_keyword'], true) ? 'sms_stop' : 'unsubscribed',
                        'source' => $source,
                        'created_at' => now(),
                    ]
                );
            } else {
                MessageSuppression::where('channel', $channel)
                    ->where('recipient_hash', $recipientHash)
                    ->delete();
            }
        }

        // 4. Security audit on opt-out
        if (! $granted) {
            Log::channel('security')->info('Customer communication consent revoked', [
                'channel' => $channel,
                'purpose' => $purpose,
                'source' => $source,
                'user_id' => $user?->id,
                'recipient_hash' => $recipientHash,
            ]);
        }

        return $consent;
    }
}
