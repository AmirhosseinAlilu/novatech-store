<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ShowIntegrationSettingsController
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'enabled' => SettingService::isIntegrationsEnabled(),
        ]);
    }
}
