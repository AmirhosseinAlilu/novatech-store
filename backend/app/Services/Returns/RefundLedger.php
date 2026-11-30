<?php

namespace App\Services\Returns;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\RefundType;
use App\Events\OrderRefunded;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\Returns\Refund;
use App\Models\Returns\ReturnRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RefundLedger
{
    public function __construct(
        private readonly TransitionOrderStatusAction $transitionOrder,
    ) {}

    /**
     * Reserve a refund against an order and payment under row-level locks.
     *
     * Invariant: Sum of committed refunds (pending, manual_pending, succeeded)
     * can NEVER exceed payment amount.
     *
     * Lock order is ALWAYS: Order -> Payment.
     *
     * @throws ValidationException
     */
    public function reserve(
        Order $order,
        Payment $payment,
        int $amount,
        RefundType $type,
        ?ReturnRequest $returnRequest = null,
        ?string $reasonCode = null,
        ?string $note = null,
        ?int $requestedBy = null,
        ?string $idempotencyKey = null,
        bool $isManual = false,
    ): Refund {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Refund amount must be greater than zero.'],
            ]);
        }

        return DB::transaction(function () use (
            $order,
            $payment,
            $amount,
            $type,
            $returnRequest,
            $reasonCode,
            $note,
            $requestedBy,
            $idempotencyKey,
            $isManual,
        ): Refund {
            // Lock order first, then payment — prevents deadlocks across concurrent requests
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

            // Check idempotency if key provided
            if (! empty($idempotencyKey)) {
                $existing = Refund::where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            // Calculate committed refunds (pending, manual_pending, succeeded)
            $committedAmount = (int) Refund::where('payment_id', $lockedPayment->id)
                ->whereIn('status', [
                    RefundStatus::Pending,
                    RefundStatus::ManualPending,
                    RefundStatus::Succeeded,
                ])
                ->sum('amount');

            $remainingRefundable = max(0, (int) $lockedPayment->amount - $committedAmount);

            if ($amount > $remainingRefundable) {
                throw ValidationException::withMessages([
                    'amount' => ["Requested refund amount ({$amount} cents) exceeds remaining refundable balance ({$remainingRefundable} cents)."],
                ]);
            }

            $status = $isManual ? RefundStatus::ManualPending : RefundStatus::Pending;

            return Refund::create([
                'id' => (string) Str::uuid(),
                'order_id' => $lockedOrder->id,
                'payment_id' => $lockedPayment->id,
                'return_request_id' => $returnRequest?->id,
                'type' => $type,
                'amount' => $amount,
                'status' => $status,
                'method' => $isManual ? 'manual' : 'gateway',
                'reason_code' => $reasonCode,
                'note' => $note,
                'requested_by' => $requestedBy,
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }

    /**
     * Mark a refund as succeeded and update ledger totals.
     *
     * Transitions order and payment to 'refunded' if fully refunded.
     */
    public function markSucceeded(
        Refund $refund,
        ?string $gatewayReference = null,
        ?string $externalReference = null,
        ?int $completedBy = null,
    ): void {
        DB::transaction(function () use ($refund, $gatewayReference, $externalReference, $completedBy): void {
            // Lock order, then payment
            $order = Order::where('id', $refund->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::where('id', $refund->payment_id)->lockForUpdate()->firstOrFail();
            $lockedRefund = Refund::where('id', $refund->id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->status === RefundStatus::Succeeded) {
                return; // already succeeded
            }

            $lockedRefund->update([
                'status' => RefundStatus::Succeeded,
                'gateway_reference' => $gatewayReference ?? $lockedRefund->gateway_reference,
                'external_reference' => $externalReference ?? $lockedRefund->external_reference,
                'completed_by' => $completedBy ?? $lockedRefund->completed_by,
                'succeeded_at' => now(),
            ]);

            // Increment refunded_total on payment and order
            $newPaymentRefunded = (int) $payment->refunded_total + (int) $lockedRefund->amount;
            $newOrderRefunded = (int) $order->refunded_total + (int) $lockedRefund->amount;

            $payment->refunded_total = $newPaymentRefunded;
            $order->refunded_total = $newOrderRefunded;
            $payment->save();
            $order->save();

            $isFullPaymentRefunded = $newPaymentRefunded >= (int) $payment->amount;

            if ($isFullPaymentRefunded) {
                $payment->status = PaymentStatus::Refunded;
                $payment->save();

                if ($order->status !== OrderStatus::Refunded) {
                    $this->transitionOrder->execute(
                        order: $order,
                        to: OrderStatus::Refunded,
                        note: 'Order has been fully refunded.',
                        actorType: 'system'
                    );
                    OrderRefunded::dispatch($order->id, $order->number, (int) $order->user_id);
                }
            }
        });
    }

    /**
     * Mark a refund attempt as failed.
     */
    public function markFailed(Refund $refund, string $reason): void
    {
        DB::transaction(function () use ($refund, $reason): void {
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'status' => RefundStatus::Failed,
                'failure_reason' => Str::limit($reason, 300, ''),
                'attempts' => $locked->attempts + 1,
            ]);
        });
    }

    /**
     * Cancel a pending or manual refund, releasing the reservation.
     */
    public function cancel(Refund $refund, string $reason): void
    {
        DB::transaction(function () use ($refund, $reason): void {
            $locked = Refund::where('id', $refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === RefundStatus::Succeeded) {
                throw new \RuntimeException('Cannot cancel an already succeeded refund.');
            }

            $locked->update([
                'status' => RefundStatus::Cancelled,
                'note' => $locked->note ? ($locked->note . ' | ' . $reason) : $reason,
            ]);
        });
    }
}
