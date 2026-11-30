<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Messaging\ConsentService;
use App\Services\Messaging\PhoneNumber;
use App\Support\ApiResponse;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class InboundSmsWebhookController extends Controller
{
    public function __invoke(string $provider, string $secret, Request $request): JsonResponse
    {
        $expectedSecret = (string) config('messaging.webhook_secret');
        if ($expectedSecret === '' || $secret === '' || ! hash_equals($expectedSecret, $secret)) {
            return ApiResponse::error('invalid_secret', 'Unauthorized webhook caller.', 401);
        }

        $senderRaw = (string) ($request->input('from') ?? $request->input('sender') ?? $request->input('receptor') ?? $request->input('mobile') ?? '');
        $textRaw = trim((string) ($request->input('message') ?? $request->input('text') ?? ''));

        // Normalize Unicode decimal digits to ASCII Latin (e.g. non-ASCII "11" -> "11")
        $normalizedText = TextNormalizer::digitsToLatin($textRaw);

        // Match standard STOP opt-out keywords
        $isStop = (bool) preg_match('/^(?:11|stop|unsub|unsubscribe|cancel|\x{0644}\x{063A}\x{0648})$/ui', $normalizedText);

        if ($isStop && ! empty($senderRaw)) {
            $phone = PhoneNumber::parse($senderRaw);
            if ($phone) {
                ConsentService::record(
                    channel: 'sms',
                    purpose: 'marketing',
                    granted: false,
                    source: 'inbound_sms_keyword',
                    recipient: $phone->national(),
                    ip: $request->ip(),
                    userAgent: $request->userAgent()
                );

                Log::channel('security')->info('Inbound SMS STOP processed', [
                    'provider' => $provider,
                    'phone_masked' => $phone->masked(),
                ]);
            }
        } else {
            Log::info('Inbound SMS received non-STOP keyword', [
                'provider' => $provider,
                'has_sender' => ! empty($senderRaw),
            ]);
        }

        return response()->json(['status' => 'received']);
    }
}
