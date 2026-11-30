<?php

namespace App\Actions\Payments;

use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Start a payment on an order.
 *
 * The action is idempotent: a `pending` payment with a live initiation is
 * reused rather than creating a new attempt — a customer who hits "pay"
 * twice lands on the same gateway session, not two parallel ones.
 *
 * When the last attempt is `failed`/`cancelled`, a new `payments` row is
 * created with a fresh `reference` so the provider sees a distinct
 * authority and the audit trail stays readable.
 */
final class InitiatePaymentAction
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function execute(Order $order, ?string $gatewayCode = null): array
    {
        if (! $order->isPayable()) {
            throw ValidationException::withMessages([
                'order' => ['This order cannot be paid.'],
            ]);
        }

        $code = $gatewayCode ?? (string) config('shop.payment.default_gateway');
        $gateway = $this->gateways->for($code);

        // A live pending attempt is reused — the gateway session is still
        // valid, and a second initiation would fork the payment.
        $pending = $order->payments()
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if ($pending !== null && $pending->initiated_at !== null) {
            return [
                'payment' => $pending,
                'redirect' => $this->redirectFor($pending),
            ];
        }

        // Either the placeholder row written at order time (pending, never
        // initiated) or a fresh attempt after a failed/cancelled one — a
        // fresh `reference` is what the callback will look the payment up
        // by.
        $payment = $pending ?? $order->payments()->create([
            'gateway' => $code,
            'amount' => $order->grand_total,
            'status' => 'pending',
            'reference' => Str::random(32),
        ]);

        $initiation = $gateway->initiate($payment);
        $payment->initiated_at = now();
        $payment->gateway_reference = $initiation['gateway_reference'];
        $payment->save();

        $payment->transactions()->create([
            'type' => 'initiate',
            'status' => 'pending',
            'gateway_reference' => $initiation['gateway_reference'],
            'meta' => $initiation['redirect'],
            'created_at' => now(),
        ]);

        return [
            'payment' => $payment,
            'redirect' => $initiation['redirect'],
        ];
    }

    /**
     * The redirect for an existing pending payment.
     */
    private function redirectFor(Payment $payment): array
    {
        $transaction = $payment->transactions()->where('type', 'initiate')->latest('id')->first();

        return $transaction?->meta ?? [
            'url' => '',
            'method' => 'GET',
        ];
    }
}
