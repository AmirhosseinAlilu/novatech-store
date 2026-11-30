<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Services\Messaging\ConsentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UpdatePreferencesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        // Support both single item and list of preferences
        $items = $request->has('preferences') && is_array($request->input('preferences'))
            ? $request->input('preferences')
            : [$request->only(['channel', 'purpose', 'granted'])];

        foreach ($items as $item) {
            $channel = (string) ($item['channel'] ?? '');
            $purpose = (string) ($item['purpose'] ?? '');
            $granted = (bool) ($item['granted'] ?? false);

            if (! in_array($channel, ['sms', 'email'], true)) {
                continue;
            }

            // Only marketing preferences can be changed by the customer
            if ($purpose !== 'marketing') {
                continue;
            }

            ConsentService::record(
                channel: $channel,
                purpose: $purpose,
                granted: $granted,
                source: 'account_settings',
                user: $user,
                ip: $request->ip(),
                userAgent: $request->userAgent()
            );
        }

        // Return refreshed preference matrix
        return (new ShowPreferencesController())->__invoke($request);
    }
}
