<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Returns\RejectReturnRequest;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use App\Notifications\Returns\ReturnRejectedNotification;
use Illuminate\Http\JsonResponse;

final class RejectReturnController extends Controller
{
    public function __invoke(
        RejectReturnRequest $request,
        ReturnRequest $returnRequest,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        $user = $request->user();
        $reasonCode = $request->input('rejection_reason_code');
        $note = $request->input('note');

        $returnRequest = $transitionAction->execute(
            returnRequest: $returnRequest,
            to: ReturnStatus::Rejected,
            note: "Reason: {$reasonCode}".($note ? " - {$note}" : ''),
            actorType: 'admin',
            actorId: $user->id,
            rejectionReasonCode: $reasonCode,
        );

        if ($customer = $returnRequest->user) {
            $customer->notify(new ReturnRejectedNotification($returnRequest, $note));
        }

        $returnRequest->loadMissing(['order', 'user', 'items.orderItem.product', 'images', 'histories']);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
