<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Orders\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class ZarinPalPaymentGateway implements PaymentGatewayInterface
{
    public function code(): string
    {
        $this->ensureConfigured();

        return 'zarinpal';
    }

    /**
     * Start a payment with ZarinPal.
     *
     * @return array{redirect: array{url: string, method: 'GET'}, gateway_reference: string}
     */
    public function initiate(Payment $payment): array
    {
        $this->ensureConfigured();

        $merchantId = (string) config('shop.payment.gateways.zarinpal.merchant_id');
        $currency = strtoupper((string) config('shop.payment.gateways.zarinpal.currency', 'IRR'));
        $amount = $this->toGatewayAmount($payment->amount, $currency);
        $order = $payment->order;

        $callbackUrl = route('api.v1.payments.callback', ['gateway' => 'zarinpal', 'ref' => $payment->reference]);
        $description = "Order #{$order->number} payment";

        $userAttributes = $order->user?->getAttributes() ?? [];
        $userPhone = array_key_exists('phone', $userAttributes) ? $userAttributes['phone'] : null;

        $metadata = array_filter([
            'email' => $order->user?->email,
            'mobile' => $order->shippingAddress?->recipient_phone ?? $userPhone,
        ]);

        $payload = [
            'merchant_id' => $merchantId,
            'amount' => $amount,
            'currency' => $currency,
            'description' => $description,
            'callback_url' => $callbackUrl,
            'metadata' => $metadata,
        ];

        $requestUrl = $this->apiBaseUrl() . 'request.json';

        try {
            $response = Http::timeout(15)
                ->connectTimeout(5)
                ->asJson()
                ->acceptJson()
                ->post($requestUrl, $payload);
        } catch (Throwable $e) {
            Log::channel('shop')->error('ZarinPal payment initiation network failure', [
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(__('zarinpal.generic'));
        }

        if (! $response->successful()) {
            Log::channel('shop')->error('ZarinPal HTTP failure', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new RuntimeException(__('zarinpal.generic'));
        }

        $body = $response->json();
        $code = $body['data']['code'] ?? null;

        if ($code !== 100) {
            $message = $this->translateCode((string) $code);
            Log::channel('shop')->warning('ZarinPal initiation rejected by gateway', [
                'code' => $code,
                'payment_id' => $payment->id,
            ]);
            throw new RuntimeException($message);
        }

        $authority = (string) ($body['data']['authority'] ?? '');
        if (empty($authority)) {
            throw new RuntimeException('ZarinPal returned empty authority token.');
        }

        $redirectUrl = $this->startPayBaseUrl() . $authority;

        return [
            'redirect' => [
                'url' => $redirectUrl,
                'method' => 'GET',
            ],
            'gateway_reference' => $authority,
        ];
    }

    /**
     * Verify payment status against ZarinPal.
     *
     * @return array{status: 'successful'|'failed'|'cancelled', gateway_reference: ?string, amount: ?int, meta?: array<string, mixed>}
     */
    public function verify(Payment $payment, array $callbackPayload): array
    {
        $this->ensureConfigured();

        $authority = $callbackPayload['Authority'] ?? $callbackPayload['authority'] ?? $payment->gateway_reference;
        $status = strtoupper((string) ($callbackPayload['Status'] ?? $callbackPayload['status'] ?? ''));

        // If customer cancelled or payment was not accepted by bank, skip verify API call
        if ($status !== 'OK') {
            return [
                'status' => 'cancelled',
                'gateway_reference' => $authority,
                'amount' => 0,
                'meta' => [
                    'status_reported' => $status,
                ],
            ];
        }

        $merchantId = (string) config('shop.payment.gateways.zarinpal.merchant_id');
        $currency = strtoupper((string) config('shop.payment.gateways.zarinpal.currency', 'IRR'));
        $amount = $this->toGatewayAmount($payment->amount, $currency);

        $verifyPayload = [
            'merchant_id' => $merchantId,
            'amount' => $amount,
            'authority' => $authority,
        ];

        $verifyUrl = $this->apiBaseUrl() . 'verify.json';

        // Attempt verify with up to 2 retries on network connection errors
        $response = null;
        $attempts = 0;
        $maxAttempts = 3;

        while ($attempts < $maxAttempts) {
            $attempts++;
            try {
                $response = Http::timeout(15)
                    ->connectTimeout(5)
                    ->asJson()
                    ->acceptJson()
                    ->post($verifyUrl, $verifyPayload);
                break;
            } catch (ConnectionException $e) {
                if ($attempts >= $maxAttempts) {
                    Log::channel('shop')->error('ZarinPal verification connection timeout exhausted', [
                        'payment_id' => $payment->id,
                        'authority' => $authority,
                        'attempts' => $attempts,
                    ]);
                    // Return pending on persistent network errors so reconcile command can retry
                    return [
                        'status' => 'pending',
                        'gateway_reference' => $authority,
                        'amount' => 0,
                        'meta' => ['error' => 'network_timeout'],
                    ];
                }
                usleep(500000); // 500ms backoff before retry
            } catch (Throwable $e) {
                Log::channel('shop')->error('ZarinPal verification unexpected failure', [
                    'payment_id' => $payment->id,
                    'error' => $e->getMessage(),
                ]);
                return [
                    'status' => 'pending',
                    'gateway_reference' => $authority,
                    'amount' => 0,
                    'meta' => ['error' => $e->getMessage()],
                ];
            }
        }

        if (! $response || ! $response->successful()) {
            return [
                'status' => 'failed',
                'gateway_reference' => $authority,
                'amount' => 0,
                'meta' => [
                    'http_status' => $response?->status(),
                ],
            ];
        }

        $data = $response->json('data') ?? [];
        $code = $data['code'] ?? null;

        // Code 100 = initial success, Code 101 = already verified success
        if ($code === 100 || $code === 101) {
            $refId = isset($data['ref_id']) ? (string) $data['ref_id'] : $authority;
            $rawPan = (string) ($data['card_pan'] ?? '');
            $maskedPan = strlen($rawPan) >= 4 ? '****' . substr($rawPan, -4) : null;

            return [
                'status' => 'successful',
                'gateway_reference' => $refId,
                'amount' => $payment->amount, // Standardized in integer minor units (cents)
                'meta' => [
                    'ref_id' => $refId,
                    'card_pan' => $maskedPan,
                    'fee' => $data['fee'] ?? null,
                    'code' => $code,
                ],
            ];
        }

        return [
            'status' => 'failed',
            'gateway_reference' => $authority,
            'amount' => 0,
            'meta' => [
                'code' => $code,
                'message' => $this->translateCode((string) $code),
            ],
        ];
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    public function refund(Payment $payment, int $amount, ?string $reason = null): array
    {
        throw new RuntimeException('Automatic refunds are not supported by the ZarinPal adapter. Manual payout required.');
    }

    private function ensureConfigured(): void
    {
        $enabled = (bool) config('shop.payment.gateways.zarinpal.enabled');
        if (! $enabled) {
            throw new RuntimeException('The ZarinPal payment gateway is not enabled.');
        }

        $merchantId = (string) config('shop.payment.gateways.zarinpal.merchant_id');
        if (empty($merchantId) || $merchantId === '00000000-0000-0000-0000-000000000000') {
            throw new RuntimeException('ZarinPal merchant ID is missing or invalid.');
        }

        $isSandbox = (bool) config('shop.payment.gateways.zarinpal.sandbox');
        if ($isSandbox && app()->environment('production')) {
            throw new RuntimeException('ZarinPal sandbox mode is prohibited in production.');
        }
    }

    private function apiBaseUrl(): string
    {
        $custom = config('shop.payment.gateways.zarinpal.base_url');
        if ($custom) {
            return rtrim((string) $custom, '/') . '/';
        }

        $isSandbox = (bool) config('shop.payment.gateways.zarinpal.sandbox');
        return $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/'
            : 'https://payment.zarinpal.com/pg/v4/payment/';
    }

    private function startPayBaseUrl(): string
    {
        $isSandbox = (bool) config('shop.payment.gateways.zarinpal.sandbox');
        return $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/StartPay/'
            : 'https://www.zarinpal.com/pg/StartPay/';
    }

    private function toGatewayAmount(int $amountInCents, string $currency): int
    {
        if ($currency === 'IRT') {
            return intdiv($amountInCents, 10);
        }

        return $amountInCents;
    }

    private function translateCode(string $code): string
    {
        $key = "zarinpal.{$code}";
        $translated = __($key);

        return $translated !== $key ? $translated : __('zarinpal.generic');
    }
}
