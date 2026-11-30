<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Orders\Payment;
use Illuminate\Support\Str;

/**
 * The test payment provider — a stand-in for a real gateway.
 *
 * Initiate sends the customer to a mock page on the frontend that mimics a
 * bank redirect; verify reads the decision the customer clicked (success,
 * failure, cancel). A real gateway would verify a signature and call an
 * API; the mock only has to prove the plumbing end-to-end.
 *
 * The production guard lives in `code()` — the mock must refuse to resolve
 * in production (unless portfolio `demo_mode` is enabled) because a payment
 * flow that pretends to work is worse than one that fails honestly. In every
 * other environment it exists so the checkout's full cycle can be exercised
 * without a real bank.
 */
final class MockPaymentGateway implements PaymentGatewayInterface
{
    public function code(): string
    {
        if (! (bool) config('shop.payment.gateways.mock.enabled')) {
            throw new \RuntimeException('The mock payment gateway is not enabled.');
        }

        if (app()->environment('production') && ! (bool) config('shop.demo_mode')) {
            throw new \RuntimeException('The mock payment gateway is not available in production.');
        }

        return 'mock';
    }

    /**
     * Start a mock payment — the customer lands on the SPA's mock page.
     */
    public function initiate(Payment $payment): array
    {
        $authority = Str::random(24);
        $frontendUrl = rtrim((string) config('shop.frontend_url'), '/');

        return [
            'redirect' => [
                'url' => "{$frontendUrl}/payment/mock/{$authority}",
                'method' => 'GET',
            ],
            'gateway_reference' => $authority,
        ];
    }

    /**
     * Read the mock's answer from the callback payload.
     *
     * A real gateway would verify a signature; the mock reads what the
     * customer clicked on the mock page — which is why the production guard
     * exists.
     */
    public function verify(Payment $payment, array $callbackPayload): array
    {
        $status = $callbackPayload['status'] ?? 'failed';

        if (! in_array($status, ['success', 'failed', 'cancelled'], true)) {
            $status = 'failed';
        }

        return [
            'status' => $status === 'success' ? 'successful' : $status,
            'gateway_reference' => $callbackPayload['authority'] ?? null,
            'amount' => (int) ($callbackPayload['amount'] ?? 0),
            'meta' => [
                'authority' => $callbackPayload['authority'] ?? null,
            ],
        ];
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    /**
     * Mock automated refund execution.
     *
     * @return array{success: bool, gateway_reference?: string, amount?: int, error?: string}
     */
    public function refund(Payment $payment, int $amount, ?string $reason = null): array
    {
        return [
            'success' => true,
            'gateway_reference' => 'mock-ref-'.\Illuminate\Support\Str::random(12),
            'amount' => $amount,
        ];
    }
}
