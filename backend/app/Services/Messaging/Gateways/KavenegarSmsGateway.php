<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Messaging\SmsMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class KavenegarSmsGateway implements SmsGatewayInterface
{
    private string $apiKey;
    private string $sender;

    public function __construct(?string $apiKey = null, ?string $sender = null)
    {
        $this->apiKey = (string) ($apiKey ?: config('messaging.kavenegar.api_key', ''));
        $this->sender = (string) ($sender ?: config('messaging.kavenegar.sender', '10008663'));
    }

    public function send(SmsMessage $message): SmsResult
    {
        if (empty($this->apiKey)) {
            return SmsResult::failure('Kavenegar API key is not configured.');
        }

        try {
            $meta = $message->params_meta ?? [];
            $receptor = $meta['raw_receptor'] ?? null;

            if (! $receptor) {
                return SmsResult::failure('Missing receptor phone number for SMS dispatch.');
            }

            // Determine if template lookup or plain send
            $templateMapping = config('messaging.kavenegar.templates', []);
            $kavenegarTemplate = $templateMapping[$message->template] ?? null;

            if ($kavenegarTemplate) {
                // Verify lookup endpoint (OTP / fast transactional pattern)
                $url = "https://api.kavenegar.com/v1/{$this->apiKey}/verify/lookup.json";
                $params = [
                    'receptor' => $receptor,
                    'template' => $kavenegarTemplate,
                    'token' => $meta['token'] ?? ($meta['code'] ?? ($meta['number'] ?? '')),
                ];

                if (isset($meta['token2']) || isset($meta['tracking'])) {
                    $params['token2'] = $meta['token2'] ?? $meta['tracking'];
                }
                if (isset($meta['token3']) || isset($meta['url'])) {
                    $params['token3'] = $meta['token3'] ?? $meta['url'];
                }

                $response = Http::timeout(10)
                    ->connectTimeout(5)
                    ->asForm()
                    ->post($url, $params);
            } else {
                // Standard send endpoint
                $url = "https://api.kavenegar.com/v1/{$this->apiKey}/sms/send.json";
                $response = Http::timeout(10)
                    ->connectTimeout(5)
                    ->asForm()
                    ->post($url, [
                        'receptor' => $receptor,
                        'sender' => $this->sender,
                        'message' => $message->body ?? '',
                    ]);
            }

            if (! $response->successful()) {
                $status = $response->status();
                return SmsResult::failure("Kavenegar HTTP error {$status}");
            }

            $data = $response->json();
            $returnStatus = $data['return']['status'] ?? null;

            if ($returnStatus !== 200) {
                $msg = $data['return']['message'] ?? 'Provider error';
                return SmsResult::failure($this->redactKey("Kavenegar error: {$msg} ({$returnStatus})"));
            }

            $entry = $data['entries'][0] ?? [];
            $messageId = (string) ($entry['messageid'] ?? uniqid('kav_', true));
            $cost = isset($entry['cost']) ? (int) $entry['cost'] : null;

            return SmsResult::success(
                providerMessageId: $messageId,
                segments: $message->segments ?: 1,
                cost: $cost
            );
        } catch (Throwable $e) {
            $safeMessage = $this->redactKey($e->getMessage());
            Log::channel('single')->error('Kavenegar dispatch exception', ['error' => $safeMessage]);
            return SmsResult::failure($safeMessage);
        }
    }

    public function balance(): ?int
    {
        if (empty($this->apiKey)) {
            return null;
        }

        try {
            $url = "https://api.kavenegar.com/v1/{$this->apiKey}/account/info.json";
            $response = Http::timeout(5)
                ->connectTimeout(3)
                ->get($url);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            return isset($data['entries']['remaincredit']) ? (int) $data['entries']['remaincredit'] : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function redactKey(string $text): string
    {
        if (empty($this->apiKey)) {
            return $text;
        }
        return str_replace($this->apiKey, '[REDACTED]', $text);
    }
}
