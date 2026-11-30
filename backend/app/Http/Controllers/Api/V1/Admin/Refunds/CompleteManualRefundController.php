<?php

namespace App\Http\Controllers\Api\V1\Admin\Refunds;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Events\Returns\RefundCompleted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Refunds\CompleteManualRefundRequest;
use App\Http\Resources\Returns\RefundResource;
use App\Models\Returns\Refund;
use App\Models\Returns\ReturnRequest;
use App\Notifications\Returns\RefundCompletedNotification;
use App\Notifications\Returns\ReturnClosedNotification;
use App\Services\Returns\RefundLedger;
use Illuminate\Http\JsonResponse;

final class CompleteManualRefundController extends Controller
{
    public function __invoke(
        CompleteManualRefundRequest $request,
        Refund $refund,
        RefundLedger $ledger,
        TransitionReturnStatusAction $transitionReturn
    ): JsonResponse {
        $user = $request->user();
        $extRef = (string) $request->input('external_reference');

        $ledger->markSucceeded(
            refund: $refund,
            externalReference: $extRef,
            completedBy: $user->id,
        );

        $refund->refresh();
        $refund->loadMissing(['order.user', 'returnRequest']);

        if ($refund->return_request_id !== null) {
            /** @var ReturnRequest|null $returnRequest */
            $returnRequest = ReturnRequest::find($refund->return_request_id);
            if ($returnRequest && $returnRequest->status === ReturnStatus::RefundPending) {
                $transitionReturn->execute(
                    returnRequest: $returnRequest,
                    to: ReturnStatus::Completed,
                    actorType: 'admin',
                    actorId: $user->id,
                    note: "Manual refund completed with bank transfer reference {$extRef}."
                );

                $returnRequest->update([
                    'completed_at' => now(),
                ]);

                if ($customer = $refund->order?->user) {
                    $customer->notify(new ReturnClosedNotification($returnRequest));
                }
            }
        }

        event(new RefundCompleted($refund));

        if ($customer = $refund->order?->user) {
            $customer->notify(new RefundCompletedNotification($refund));
        }

        return (new RefundResource($refund))->response();
    }
}
