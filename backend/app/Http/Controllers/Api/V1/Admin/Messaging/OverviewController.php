<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\SmsMessage;
use App\Services\Messaging\Gateways\KavenegarSmsGateway;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

final class OverviewController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $today = Carbon::today()->toDateString();
        $totalSentToday = (int) Cache::get("sms_count:total:{$today}", 0);
        $dailyCap = (int) config('messaging.sms.daily_cap', 5000);

        $sent24h = SmsMessage::where('created_at', '>=', now()->subHours(24))
            ->where('status', 'sent')
            ->count();

        $failed24h = SmsMessage::where('created_at', '>=', now()->subHours(24))
            ->where('status', 'failed')
            ->count();

        $activeSuppressions = MessageSuppression::count();
        $driver = (string) config('messaging.sms.driver', 'null');
        $enabled = (bool) SettingService::get('messaging.sms.enabled', true);

        $balance = null;
        if ($driver === 'kavenegar') {
            try {
                $balance = app(KavenegarSmsGateway::class)->balance();
            } catch (\Throwable) {
                $balance = null;
            }
        }

        return ApiResponse::success([
            'enabled' => $enabled,
            'driver' => $driver,
            'balance' => $balance,
            'sent_today' => $totalSentToday,
            'daily_cap' => $dailyCap,
            'sent_24h' => $sent24h,
            'failed_24h' => $failed24h,
            'active_suppressions' => $activeSuppressions,
        ]);
    }
}
