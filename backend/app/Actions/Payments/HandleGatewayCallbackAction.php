<?php

namespace App\Actions\Payments;

use App\Enums\PaymentStatus;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The gateway's answer — the moment money is confirmed (or not).
 *
 * Resolves gateway verification and delegates core order settlement to ApplyGatewayVerificationAction.
 */
final class HandleGatewayCallbackAction
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly ApplyGatewayVerificationAction $applyVerification,
    ) {}

    /**
     * @param  string  $reference  the `ref` token the callback carries
     * @param  array<string, mixed>  $payload  the raw callback params (GET or POST)
     * @return string  the URL to redirect the customer to
     */
    public function execute(string $reference, array $payload): string
    {
        $payment = Payment::query()->where('reference', $reference)->first();

        if ($payment === null) {
            Log::channel('shop')->warning('payment callback for unknown reference', [
                'reference' => $reference,
                'payload_keys' => array_keys($payload),
            ]);

            return $this->resultUrl(null, 'failed');
        }

        $gateway = $this->gateways->for($payment->gateway);

        return DB::transaction(function () use ($payment, $gateway, $payload): string {
            $payment->refresh();

            if ($payment->status !== PaymentStatus::Pending) {
                // Already settled — a duplicate callback must not pay twice.
                $outcome = $payment->status === PaymentStatus::Successful ? 'success' : 'failed';
                return $this->resultUrl($payment->order, $outcome);
            }

            $order = $payment->order()->lockForUpdate()->first();

            // The callback's own claims are not trusted — verify against the provider.
            $verification = $gateway->verify($payment, $payload);

            $result = $this->applyVerification->execute($payment, $order, $verification);

            $outcome = $result['status'] === 'successful' ? 'success' : $result['status'];
            return $this->resultUrl($order, $outcome);
        }, 3);
    }

    private function resultUrl(?Order $order, string $status): string
    {
        $frontend = rtrim((string) config('shop.frontend_url'), '/');
        $number = $order?->number ?? 'unknown';

        return "{$frontend}/checkout/result/{$number}?payment={$status}";
    }
}
