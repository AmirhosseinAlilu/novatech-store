<?php

namespace App\Console\Commands\Messaging;

use App\Models\Messaging\SmsMessage;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class GetLastOtpCommand extends Command
{
    protected $signature = 'e2e:last-otp {phone : Mobile phone number (E.164 or US 10-digit)}';

    protected $description = 'Retrieve the last OTP generated for a phone number (testing and local development only)';

    public function handle(): int
    {
        if (app()->environment('production') || config('app.env') === 'production') {
            $this->error('This command is strictly disabled in production environments.');
            return self::FAILURE;
        }

        $phoneInput = (string) $this->argument('phone');
        $phone = PhoneNumber::parse($phoneInput);
        if (! $phone) {
            $this->error("Invalid phone number: [{$phoneInput}]");
            return self::FAILURE;
        }

        $phoneHash = $phone->hash((string) config('messaging.hash_key', config('app.key')));

        // 1. Try Cache
        $code = Cache::get("e2e:last_otp:{$phoneHash}");

        // 2. Fallback to latest sms_message if body was stored
        if (! $code) {
            $latestMessage = SmsMessage::where('recipient_hash', $phoneHash)
                ->where('purpose', 'otp')
                ->latest()
                ->first();

            if ($latestMessage && $latestMessage->body) {
                if (preg_match('/\b(\d{6})\b/', $latestMessage->body, $matches)) {
                    $code = $matches[1];
                }
            }
        }

        if (! $code) {
            $this->warn("No active OTP code found for [{$phone->masked()}].");
            return self::FAILURE;
        }

        $this->line($code);
        return self::SUCCESS;
    }
}
