<?php

namespace App\Contracts;

use App\Models\Orders\Payment;

/**
 * What a payment provider must answer.
 *
 * `initiate()` hands the customer to the provider and returns where to
 * send them. `verify()` is called on the callback to decide whether the
 * money actually arrived — the gateway's own answer is the source of
 * truth, not the query string's claimed status.
 *
 * `refund()` is deliberately `NotSupported` here — refund execution is a
 * Phase 12 concern, and a gateway that throws it stays honest until then.
 */
interface PaymentGatewayInterface
{
    /**
     * The provider's code — 'mock', 'zarinpal', …
     */
    public function code(): string;

    /**
     * Start a payment.
     *
     * @param  array{url: string, method: 'GET'|'POST', fields?: array<string, string>}  $redirect
     * @return array{redirect: array{url: string, method: string, fields?: array<string, string>}, gateway_reference: string}
     */
    public function initiate(Payment $payment): array;

    /**
     * Whether the gateway's callback says the money arrived.
     *
     * The callback's own claims are not trusted — the provider is asked to
     * verify against its own records, and the answer is what the order
     * transitions on. A mocked gateway still has to prove the same shape.
     *
     * @return array{status: 'successful'|'failed'|'cancelled', gateway_reference: ?string, amount: ?int, meta?: array<string, mixed>}
     */
    public function verify(Payment $payment, array $callbackPayload): array;

    /**
     * Whether the provider supports automated refunds.
     */
    public function supportsRefund(): bool;

    /**
     * Execute a refund against a payment.
     *
     * @return array{success: bool, gateway_reference?: ?string, amount?: int, error?: ?string}
     */
    public function refund(Payment $payment, int $amount, ?string $reason = null): array;
}
