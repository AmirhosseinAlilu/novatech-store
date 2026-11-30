<?php

namespace App\Actions\Payments;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Events\PaymentFailed;
use App\Models\CouponUsage;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\Log;

/**
 * Core settlement logic for gateway verifications (shared between callback and background reconciliation).
 *
 * Idempotently applies verified payment outcomes to orders, inventory ledgers, coupons, and events.
 */
final class ApplyGatewayVerificationAction
{
    public function __construct(
        private readonly TransitionOrderStatusAction $transition,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * @param  array{status: 'successful'|'failed'|'cancelled', gateway_reference: ?string, amount: ?int, meta?: array<string, mixed>}  $verification
     * @return array{status: string, requires_refund: bool}
     */
    public function execute(Payment $payment, Order $order, array $verification): array
    {
        if ($payment->status !== PaymentStatus::Pending) {
            return [
                'status' => $payment->status === PaymentStatus::Successful ? 'successful' : 'failed',
                'requires_refund' => (bool) $payment->requires_refund,
            ];
        }

        // Record verification transaction attempt
        $payment->transactions()->create([
            'type' => 'verification',
            'status' => $verification['status'],
            'gateway_reference' => $verification['gateway_reference'],
            'meta' => $verification['meta'] ?? [],
            'created_at' => now(),
        ]);

        $reportedAmount = $verification['amount'] ?? null;
        if ($reportedAmount !== null && $reportedAmount !== $payment->amount) {
            Log::channel('shop')->critical('payment amount mismatch', [
                'payment_id' => $payment->id,
                'expected' => $payment->amount,
                'reported' => $reportedAmount,
            ]);
            $verification['status'] = 'failed';
        }

        if ($verification['status'] === 'successful') {
            return $this->handleSuccess($payment, $order);
        }

        return $this->handleFailure($payment, $order, $verification['status']);
    }

    private function handleSuccess(Payment $payment, Order $order): array
    {
        if (! $order->isPayable()) {
            $canRecover = $this->tryReReserveAndCommit($order);

            $payment->status = PaymentStatus::Successful;
            $payment->paid_at = now();
            $payment->requires_refund = ! $canRecover;
            $payment->save();

            if (! $canRecover) {
                Log::channel('shop')->critical('late successful payment, requires refund', [
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                ]);

                return [
                    'status' => 'successful',
                    'requires_refund' => true,
                ];
            }

            $this->transition->execute($order, OrderStatus::Paid, 'late_payment', 'system', null, ['payment_id' => $payment->id]);
            OrderPaid::dispatch($order->id, $order->number, $order->user_id, $payment->id);

            return [
                'status' => 'successful',
                'requires_refund' => false,
            ];
        }

        $payment->status = PaymentStatus::Successful;
        $payment->paid_at = now();
        $payment->requires_refund = false;
        $payment->save();

        // Commit held inventory
        foreach ($order->items as $item) {
            $variant = $item->variant;
            if ($variant !== null) {
                $this->inventory->commit($variant, $item->quantity, $item);
            }
        }

        // Finalize coupon
        CouponUsage::query()
            ->where('order_id', $order->id)
            ->whereNull('released_at')
            ->update(['released_at' => now()]);

        $this->transition->execute($order, OrderStatus::Paid, 'paid', 'system', null, ['payment_id' => $payment->id]);
        OrderPaid::dispatch($order->id, $order->number, $order->user_id, $payment->id);

        return [
            'status' => 'successful',
            'requires_refund' => false,
        ];
    }

    private function handleFailure(Payment $payment, Order $order, string $status): array
    {
        $payment->status = $status === 'cancelled' ? PaymentStatus::Cancelled : PaymentStatus::Failed;
        $payment->save();

        PaymentFailed::dispatch($order->id, $order->number, $payment->id, $payment->status->value);

        return [
            'status' => $payment->status->value,
            'requires_refund' => false,
        ];
    }

    private function tryReReserveAndCommit(Order $order): bool
    {
        $order->refresh();

        if ($order->status !== OrderStatus::Cancelled) {
            return false;
        }

        if ($order->items->isEmpty()) {
            return false;
        }

        try {
            foreach ($order->items as $item) {
                $variant = ProductVariant::query()->lockForUpdate()->find($item->variant_id);
                if ($variant === null || ! $this->inventory->reserve($variant, $item->quantity)) {
                    throw new \RuntimeException('Could not re-reserve stock');
                }
            }

            foreach ($order->items as $item) {
                $variant = $item->variant;
                if ($variant !== null) {
                    $this->inventory->commit($variant, $item->quantity);
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
