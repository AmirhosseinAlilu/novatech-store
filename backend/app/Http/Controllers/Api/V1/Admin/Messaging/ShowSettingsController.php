<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Services\Messaging\SmsTemplateRegistry;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ShowSettingsController extends Controller
{
    public function __invoke(SmsTemplateRegistry $templateRegistry): JsonResponse
    {
        return ApiResponse::success([
            'enabled' => (bool) SettingService::get('messaging.sms.enabled', true),
            'driver' => config('messaging.sms.driver', 'null'),
            'daily_cap' => (int) SettingService::get('messaging.sms.daily_cap', 5000),
            'otp_global_daily_cap' => (int) config('messaging.otp.global_daily_cap', 3000),
            'quiet_hours' => config('messaging.quiet_hours'),
            'templates' => $templateRegistry->all(),
        ]);
    }
}
