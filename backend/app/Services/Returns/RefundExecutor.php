<?php

namespace App\Services\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\RefundStatus;
use App\Enums\ReturnStatus;
use App\Events\Returns\RefundCompleted;
use App\Models\Returns\Refund;
use App\Models\User;
use App\Notifications\Returns\RefundCompletedNotification;
use App\Notifications\Returns\ReturnClosedNotification;
use App\Services\Payments\PaymentGatewayManager;
use Throwable;

final class RefundExecutor
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
        private readonly RefundLedger $refundLedger,
        private readonly TransitionReturnStatusAction $transitionReturn,
    ) {}

    /**
     * Execute a refund attempt.
     *
     * @return array{
     *   success: bool,
     *   status: string,
     *   message?: string,
     *   error?: string,
     *   refund: Refund,
     * }
     */
    public function execute(Refund $refund, ?User $actor = null): array
    {
        if ($refund->status === RefundStatus::Succeeded) {
            return [
                'success' => true,
                'status' => RefundStatus::Succeeded->value,
                'refund' => $refund,
            ];
        }

        $refund->loadMissing(['payment', 'order.user', 'returnRequest']);
        $gatewayCode = $refund->payment->gateway ?? 'mock';

        $gateway = $this->gatewayManager->for($gatewayCode);

        // If gateway does not support automated refund, route to manual pending
        if (! $gateway->supportsRefund()) {
            $refund->update([
                'status' => RefundStatus::ManualPending,
                'method' => 'manual',
            ]);

            return [
                'success' => true,
                'status' => RefundStatus::ManualPending->value,
                'message' => 'Payment gateway does not support automated refunds. Manual transfer is required.',
                'refund' => $refund->fresh(),
            ];
        }

        // Execute automated refund via gateway
        try {
            $res = $gateway->refund(
                $refund->payment,
                (int) $refund->amount,
                $refund->reason_code ?? 'Customer Return / Partial Refund'
            );

            if ($res['success'] ?? false) {
                $this->refundLedger->markSucceeded(
                    refund: $refund,
                    gatewayReference: $res['gateway_reference'] ?? null,
                    completedBy: $actor?->id,
                );

                $refund->refresh();

                // If tied to return request, transition it to completed
                if ($refund->returnRequest && $refund->returnRequest->status === ReturnStatus::RefundPending) {
                    $this->transitionReturn->execute(
                        returnRequest: $refund->returnRequest,
                        to: ReturnStatus::Completed,
                        actorType: $actor ? 'admin' : 'system',
                        actorId: $actor?->id,
                        note: 'Online gateway refund succeeded and the return request was completed.'
                    );

                    $refund->returnRequest->update([
                        'completed_at' => now(),
                    ]);

                    if ($user = $refund->order?->user) {
                        $user->notify(new ReturnClosedNotification($refund->returnRequest));
                    }
                }

                // Dispatch events and customer notification
                event(new RefundCompleted($refund));

                if ($user = $refund->order?->user) {
                    $user->notify(new RefundCompletedNotification($refund));
                }

                return [
                    'success' => true,
                    'status' => RefundStatus::Succeeded->value,
                    'refund' => $refund,
                ];
            }

            $errMsg = $res['error'] ?? 'Gateway error occurred while processing refund.';
            $this->refundLedger->markFailed($refund, $errMsg);

            return [
                'success' => false,
                'status' => RefundStatus::Failed->value,
                'error' => $errMsg,
                'refund' => $refund->fresh(),
            ];
        } catch (Throwable $e) {
            $this->refundLedger->markFailed($refund, $e->getMessage());

            return [
                'success' => false,
                'status' => RefundStatus::Failed->value,
                'error' => $e->getMessage(),
                'refund' => $refund->fresh(),
            ];
        }
    }
}
