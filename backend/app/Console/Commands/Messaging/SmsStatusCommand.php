<?php

namespace App\Console\Commands\Messaging;

use App\Services\Messaging\Gateways\KavenegarSmsGateway;
use App\Services\Messaging\Gateways\LogSmsGateway;
use App\Services\Messaging\Gateways\NullSmsGateway;
use App\Services\Messaging\Gateways\SmsGatewayInterface;
use App\Services\Settings\SettingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class SmsStatusCommand extends Command
{
    protected $signature = 'sms:status';

    protected $description = 'Report current SMS gateway driver, operational status, usage caps, and credit balance';

    public function handle(): int
    {
        $driver = (string) config('messaging.sms.driver', 'log');
        $enabled = (bool) SettingService::get('messaging.sms.enabled', true);

        $today = Carbon::today()->toDateString();
        $totalSentToday = (int) Cache::get("sms_count:total:{$today}", 0);
        $totalCap = (int) config('messaging.sms.daily_cap', 5000);

        $otpSentToday = (int) Cache::get("sms_count:otp:{$today}", 0);
        $otpCap = (int) config('messaging.otp.global_daily_cap', 3000);

        $gateway = $this->resolveGateway($driver);
        $balance = $gateway->balance();
        $balanceFormatted = $balance !== null ? '$' . number_format($balance / 100, 2) . ' USD' : 'N/A';

        $this->table(
            ['Metric / Setting', 'Value'],
            [
                ['Gateway Driver', $driver],
                ['Kill Switch (Operational)', $enabled ? 'ENABLED (Accepting)' : 'DISABLED (Kill switch active)'],
                ['Today Total SMS Sent', "{$totalSentToday} / {$totalCap}"],
                ['Today OTP SMS Sent', "{$otpSentToday} / {$otpCap}"],
                ['Provider Account Balance', $balanceFormatted],
            ]
        );

        return Command::SUCCESS;
    }

    private function resolveGateway(string $driver): SmsGatewayInterface
    {
        return match ($driver) {
            'kavenegar' => app(KavenegarSmsGateway::class),
            'null' => app(NullSmsGateway::class),
            default => app(LogSmsGateway::class),
        };
    }
}
