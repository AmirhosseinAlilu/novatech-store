<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Models\Messaging\CommunicationPreference;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowPreferencesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $savedPrefs = CommunicationPreference::where('user_id', $user->id)
            ->get()
            ->keyBy(fn ($item) => "{$item->channel}_{$item->purpose}");

        $matrix = [
            [
                'channel' => 'sms',
                'purpose' => 'transactional',
                'granted' => true,
                'read_only' => true,
                'title' => 'Transactional & Order SMS',
                'description' => 'Order status updates, invoices, and payment confirmations',
            ],
            [
                'channel' => 'sms',
                'purpose' => 'security',
                'granted' => true,
                'read_only' => true,
                'title' => 'Security SMS',
                'description' => 'Sign-in verification codes and account security alerts',
            ],
            [
                'channel' => 'sms',
                'purpose' => 'marketing',
                'granted' => (bool) ($savedPrefs->get('sms_marketing')?->granted ?? false),
                'read_only' => false,
                'title' => 'Promotional & Deal SMS',
                'description' => 'Special discounts, seasonal sales, and store offers',
            ],
            [
                'channel' => 'email',
                'purpose' => 'transactional',
                'granted' => true,
                'read_only' => true,
                'title' => 'Transactional Emails',
                'description' => 'Order invoices and payment receipts',
            ],
            [
                'channel' => 'email',
                'purpose' => 'marketing',
                'granted' => (bool) ($savedPrefs->get('email_marketing')?->granted ?? false),
                'read_only' => false,
                'title' => 'Email Newsletter & Promotions',
                'description' => 'Weekly deals, new arrivals, and special offers',
            ],
        ];

        return ApiResponse::success(['preferences' => $matrix]);
    }
}
