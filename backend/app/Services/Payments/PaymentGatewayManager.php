<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use RuntimeException;

/**
 * Pick which gateway answers a payment.
 *
 * The checkout does not name concrete providers — it names a code, and the
 * manager resolves it. Adding a real provider (ZarinPal, for instance) is a
 * line in `config/shop.php` and a class that implements
 * `PaymentGatewayInterface`; nothing else has to change.
 */
final class PaymentGatewayManager
{
    /** @var array<string, PaymentGatewayInterface> */
    private array $resolved = [];

    public function for(string $code): PaymentGatewayInterface
    {
        if (! isset($this->resolved[$code])) {
            $this->resolved[$code] = $this->resolve($code);
        }

        return $this->resolved[$code];
    }

    /**
     * Whether a gateway is usable right now.
     */
    public function available(string $code): bool
    {
        if (! config("shop.payment.gateways.{$code}.enabled")) {
            return false;
        }

        if ($code === 'mock' && app()->environment('production') && ! (bool) config('shop.demo_mode')) {
            return false;
        }

        return true;
    }

    private function resolve(string $code): PaymentGatewayInterface
    {
        return match ($code) {
            'mock' => new MockPaymentGateway(),
            'zarinpal' => app(ZarinPalPaymentGateway::class),
            default => throw new RuntimeException("Unknown payment gateway [{$code}]."),
        };
    }
}
