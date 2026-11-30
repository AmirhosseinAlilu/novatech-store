<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Returns\CancelReturnRequestRequest;
use App\Http\Resources\Returns\ReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;

final class CancelReturnRequestController extends Controller
{
    public function __invoke(
        CancelReturnRequestRequest $request,
        ReturnRequest $returnRequest,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        $user = $request->user();

        if ($returnRequest->user_id !== $user->id) {
            abort(403, 'You do not have permission to access this return request.');
        }

        $reason = $request->input('reason', 'Cancelled by customer');

        $transitionAction->execute(
            returnRequest: $returnRequest,
            to: ReturnStatus::Cancelled,
            actorType: 'customer',
            actorId: $user->id,
            note: $reason
        );

        $returnRequest->update([
            'cancel_reason' => $reason,
        ]);

        $returnRequest->loadMissing(['order', 'items.orderItem.product', 'images', 'histories']);

        return (new ReturnRequestResource($returnRequest))->response();
    }
}
