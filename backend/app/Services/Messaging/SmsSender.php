<?php

namespace App\Services\Messaging;

use App\Jobs\SendSmsJob;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\SmsMessage;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

final class SmsSender
{
    public function __construct(
        private MessagingHasher $hasher,
        private SmsTemplateRegistry $templateRegistry
    ) {}

    /**
     * Check if the SMS delivery pipeline is available and within budget.
     */
    public function isAvailable(string $purpose = 'otp'): bool
    {
        $enabled = (bool) SettingService::get('messaging.sms.enabled', true);
        if (! $enabled) {
            return false;
        }

        $today = Carbon::today()->toDateString();
        $totalSentToday = (int) Cache::get("sms_count:total:{$today}", 0);
        $dailyCap = (int) config('messaging.sms.daily_cap', 5000);

        if ($totalSentToday >= $dailyCap) {
            return false;
        }

        if ($purpose === 'otp') {
            $otpSentToday = (int) Cache::get("sms_count:otp:{$today}", 0);
            $otpDailyCap = (int) config('messaging.otp.global_daily_cap', 3000);
            if ($otpSentToday >= $otpDailyCap) {
                return false;
            }
        }

        return true;
    }

    /**
     * Dispatch an SMS through the verified messaging pipeline.
     *
     * @param string $purpose 'otp'|'transactional'|'security'|'marketing'|'stock_alert'
     * @param PhoneNumber|string $recipient
     * @param string $template
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     */
    public function dispatch(
        string $purpose,
        PhoneNumber|string $recipient,
        string $template,
        array $params = [],
        array $options = []
    ): SmsMessage {
        $phone = $recipient instanceof PhoneNumber ? $recipient : PhoneNumber::parse((string) $recipient);
        if (! $phone) {
            throw new \InvalidArgumentException('Invalid phone number provided to SmsSender.');
        }

        $recipientHash = $phone->hash((string) config('messaging.hash_key', config('app.key')));
        $recipientMasked = $phone->masked();
        $userId = $options['user_id'] ?? null;
        $dedupeKey = $options['dedupe_key'] ?? null;

        // Idempotency check: if dedupe_key already exists, return existing record
        if ($dedupeKey) {
            $existing = SmsMessage::where('dedupe_key', $dedupeKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        // 1. Kill Switch Check
        $enabled = (bool) SettingService::get('messaging.sms.enabled', true);
        if (! $enabled) {
            return $this->createOutboxRecord(
                purpose: $purpose,
                recipientHash: $recipientHash,
                recipientMasked: $recipientMasked,
                template: $template,
                params: $params,
                status: 'skipped_disabled',
                userId: $userId,
                dedupeKey: $dedupeKey,
                rawReceptor: $phone->national()
            );
        }

        // 2. Budget / Daily Cap Check
        $today = Carbon::today()->toDateString();
        $totalSentToday = (int) Cache::get("sms_count:total:{$today}", 0);
        $dailyCap = (int) config('messaging.sms.daily_cap', 5000);

        if ($totalSentToday >= $dailyCap) {
            return $this->createOutboxRecord(
                purpose: $purpose,
                recipientHash: $recipientHash,
                recipientMasked: $recipientMasked,
                template: $template,
                params: $params,
                status: 'skipped_budget',
                userId: $userId,
                dedupeKey: $dedupeKey,
                rawReceptor: $phone->national()
            );
        }

        if ($purpose === 'otp') {
            $otpSentToday = (int) Cache::get("sms_count:otp:{$today}", 0);
            $otpDailyCap = (int) config('messaging.otp.global_daily_cap', 3000);
            if ($otpSentToday >= $otpDailyCap) {
                return $this->createOutboxRecord(
                    purpose: $purpose,
                    recipientHash: $recipientHash,
                    recipientMasked: $recipientMasked,
                    template: $template,
                    params: $params,
                    status: 'skipped_budget',
                    userId: $userId,
                    dedupeKey: $dedupeKey,
                    rawReceptor: $phone->national()
                );
            }
        }

        // 3. Suppression Check (marketing & stock_alert)
        if (in_array($purpose, ['marketing', 'stock_alert'], true)) {
            $isSuppressed = MessageSuppression::where('channel', 'sms')
                ->where('recipient_hash', $recipientHash)
                ->exists();

            if ($isSuppressed) {
                return $this->createOutboxRecord(
                    purpose: $purpose,
                    recipientHash: $recipientHash,
                    recipientMasked: $recipientMasked,
                    template: $template,
                    params: $params,
                    status: 'suppressed',
                    userId: $userId,
                    dedupeKey: $dedupeKey,
                    rawReceptor: $phone->national()
                );
            }
        }

        // 4. Marketing Consent Check (marketing purpose only)
        if ($purpose === 'marketing') {
            $hasConsent = false;
            if ($userId) {
                $hasConsent = (bool) CommunicationPreference::where('user_id', $userId)
                    ->where('channel', 'sms')
                    ->where('purpose', 'marketing')
                    ->value('granted');
            }

            if (! $hasConsent) {
                return $this->createOutboxRecord(
                    purpose: $purpose,
                    recipientHash: $recipientHash,
                    recipientMasked: $recipientMasked,
                    template: $template,
                    params: $params,
                    status: 'suppressed',
                    userId: $userId,
                    dedupeKey: $dedupeKey,
                    rawReceptor: $phone->national()
                );
            }
        }

        // 5. Quiet Hours Check (marketing purpose only)
        $availableAt = null;
        if ($purpose === 'marketing') {
            $tz = (string) config('messaging.quiet_hours.timezone', config('app.display_timezone', 'UTC'));
            $nowTz = Carbon::now($tz);
            $startHour = (int) explode(':', config('messaging.quiet_hours.start', '21:00'))[0];
            $endHour = (int) explode(':', config('messaging.quiet_hours.end', '09:00'))[0];

            $currentHour = (int) $nowTz->format('H');
            $inQuietHours = ($currentHour >= $startHour || $currentHour < $endHour);

            if ($inQuietHours) {
                $target = $nowTz->copy();
                if ($currentHour >= $startHour) {
                    $target->addDay();
                }
                $target->setTime($endHour, 5, 0); // 09:05 next morning
                $availableAt = $target->setTimezone('UTC');
            }
        }

        // 6. Render Body & Estimate Segments
        $renderedBody = $this->templateRegistry->render($template, $params);
        $segments = $this->templateRegistry->estimateSegments($renderedBody);

        // Privacy rule: OTP code must NEVER be stored in production plaintext unless explicitly enabled in config
        $storePlaintext = (bool) config('messaging.otp.store_plaintext', false);
        $persistedBody = ($purpose === 'otp' && ! $storePlaintext) ? null : $renderedBody;

        // 7. Persist Outbox Row
        $message = $this->createOutboxRecord(
            purpose: $purpose,
            recipientHash: $recipientHash,
            recipientMasked: $recipientMasked,
            template: $template,
            params: array_merge($params, ['raw_receptor' => $phone->national()]),
            status: 'queued',
            userId: $userId,
            dedupeKey: $dedupeKey,
            rawReceptor: $phone->national(),
            body: $persistedBody,
            segments: $segments,
            availableAt: $availableAt
        );

        // 8. Queue Sending Job
        if ($availableAt && $availableAt->isFuture()) {
            SendSmsJob::dispatch($message->id)->delay($availableAt);
        } else {
            SendSmsJob::dispatch($message->id);
        }

        return $message;
    }

    private function createOutboxRecord(
        string $purpose,
        string $recipientHash,
        string $recipientMasked,
        string $template,
        array $params,
        string $status,
        ?int $userId,
        ?string $dedupeKey,
        string $rawReceptor,
        ?string $body = null,
        int $segments = 1,
        ?Carbon $availableAt = null
    ): SmsMessage {
        return SmsMessage::create([
            'purpose' => $purpose,
            'recipient_hash' => $recipientHash,
            'recipient_masked' => $recipientMasked,
            'template' => $template,
            'body' => $body,
            'params_meta' => array_merge($params, ['raw_receptor' => $rawReceptor]),
            'dedupe_key' => $dedupeKey,
            'status' => $status,
            'segments' => $segments,
            'user_id' => $userId,
            'available_at' => $availableAt,
        ]);
    }
}
