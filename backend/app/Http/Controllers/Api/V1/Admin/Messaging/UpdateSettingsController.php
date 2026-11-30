<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Messaging\SmsTemplateRegistry;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UpdateSettingsController extends Controller
{
    public function __invoke(Request $request, SmsTemplateRegistry $templateRegistry): JsonResponse
    {
        $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'daily_cap' => ['sometimes', 'integer', 'min:1'],
        ]);

        if ($request->has('enabled')) {
            SettingService::set('messaging.sms.enabled', (bool) $request->input('enabled'));
        }

        if ($request->has('daily_cap')) {
            SettingService::set('messaging.sms.daily_cap', (int) $request->input('daily_cap'));
        }

        AuditLogger::record(
            action: 'messaging.settings_updated',
            entityType: 'settings',
            entityId: 0,
            userId: $request->user()->id,
            metadata: $request->only(['enabled', 'daily_cap'])
        );

        return (new ShowSettingsController())->__invoke($templateRegistry);
    }
}
