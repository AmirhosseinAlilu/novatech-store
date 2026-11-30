<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\UpdateIntegrationSettingsRequest;
use App\Services\AuditLogger;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class UpdateIntegrationSettingsController
{
    public function __invoke(UpdateIntegrationSettingsRequest $request): JsonResponse
    {
        $enabled = $request->boolean('enabled');
        SettingService::set('integrations.enabled', $enabled);

        AuditLogger::record(
            'integrations.kill_switch',
            'setting',
            0,
            $request->user()?->id,
            ['enabled' => $enabled]
        );

        return ApiResponse::success([
            'enabled' => SettingService::isIntegrationsEnabled(),
        ]);
    }
}
