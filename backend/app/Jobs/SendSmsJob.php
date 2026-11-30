<?php

namespace App\Jobs;

use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use App\Services\Alerts\AlertNotifier;
use App\Services\Messaging\Gateways\KavenegarSmsGateway;
use App\Services\Messaging\Gateways\LogSmsGateway;
use App\Services\Messaging\Gateways\NullSmsGateway;
use App\Services\Messaging\Gateways\SmsGatewayInterface;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SendSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 60];

    public function __construct(
        public int $smsMessageId
    ) {}

    public function handle(AlertNotifier $alertNotifier): void
    {
        $message = SmsMessage::find($this->smsMessageId);
        if (! $message || $message->status !== 'queued') {
            return;
        }

        // Special OTP validation: refuse delivery if OTP challenge has already expired
        if ($message->purpose === 'otp') {
            $this->tries = 2;

            $meta = $message->params_meta ?? [];
            $challengeId = $meta['challenge_id'] ?? null;
            if ($challengeId) {
                $challenge = OtpChallenge::find($challengeId);
                if ($challenge && $challenge->isExpired()) {
                    $message->update([
                        'status' => 'failed',
                        'error' => 'OTP challenge expired prior to SMS send attempt.',
                    ]);
                    return;
                }
            }
        }

        $gateway = $this->resolveGateway();

        try {
            $result = $gateway->send($message);

            if ($result->isSuccessful()) {
                $message->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'provider' => config('messaging.sms.driver', 'log'),
                    'provider_message_id' => $result->providerMessageId(),
                    'cost' => $result->cost(),
                    'segments' => $result->segments(),
                ]);

                $this->incrementDailyCounters($message);
            } else {
                $message->update([
                    'status' => 'failed',
                    'error' => $result->error(),
                ]);

                $this->recordFailureAndAlertIfNeeded($alertNotifier, $result->error());
            }
        } catch (Throwable $e) {
            $errorMsg = mb_substr($e->getMessage(), 0, 300, 'UTF-8');
            $message->update([
                'status' => 'failed',
                'error' => $errorMsg,
            ]);

            $this->recordFailureAndAlertIfNeeded($alertNotifier, $errorMsg);
        }
    }

    private function resolveGateway(): SmsGatewayInterface
    {
        $driver = config('messaging.sms.driver', 'log');

        return match ($driver) {
            'kavenegar' => app(KavenegarSmsGateway::class),
            'null' => app(NullSmsGateway::class),
            default => app(LogSmsGateway::class),
        };
    }

    private function incrementDailyCounters(SmsMessage $message): void
    {
        $today = Carbon::today()->toDateString();

        // Increment total SMS count
        $totalKey = "sms_count:total:{$today}";
        Cache::increment($totalKey);
        Cache::put("{$totalKey}:ttl", true, 86400 * 2);

        // Increment purpose-specific count
        if ($message->purpose === 'otp') {
            $otpKey = "sms_count:otp:{$today}";
            Cache::increment($otpKey);
            Cache::put("{$otpKey}:ttl", true, 86400 * 2);
        } elseif ($message->purpose === 'marketing') {
            $mktKey = "sms_count:marketing:{$today}";
            Cache::increment($mktKey);
            Cache::put("{$mktKey}:ttl", true, 86400 * 2);
        }
    }

    private function recordFailureAndAlertIfNeeded(AlertNotifier $alertNotifier, ?string $error): void
    {
        $minute = floor(time() / 600); // 10-minute slot
        $burstKey = "sms_failures:burst:{$minute}";

        $failures = (int) Cache::increment($burstKey);
        Cache::put("{$burstKey}:ttl", true, 600);

        if ($failures >= 10 && ! Cache::has("sms_failures:alerted:{$minute}")) {
            Cache::put("sms_failures:alerted:{$minute}", true, 600);

            $alertNotifier->notify(
                level: 'critical',
                title: 'SMS Gateway Delivery Burst Failures',
                message: "SMS gateway encountered {$failures} delivery failures in the last 10 minutes. Latest error: {$error}"
            );
        }
    }
}
