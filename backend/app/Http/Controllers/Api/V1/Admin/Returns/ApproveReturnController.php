<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Returns\ApproveReturnRequest;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;

final class ApproveReturnController extends Controller
{
    public function __invoke(
        ApproveReturnRequest $request,
        ReturnRequest $returnRequest,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        $user = $request->user();
        $note = $request->input('note', 'Return request approved by support.');

        $transitionAction->execute(
            returnRequest: $returnRequest,
            to: ReturnStatus::Approved,
            actorType: 'admin',
            actorId: $user->id,
            note: $note
        );

        $returnRequest->update([
            'approved_at' => now(),
        ]);

        event(new \App\Events\Returns\ReturnApproved($returnRequest));

        if ($customer = $returnRequest->user) {
            $customer->notify(new \App\Notifications\Returns\ReturnApprovedNotification($returnRequest));
        }

        $returnRequest->loadMissing(['order', 'user', 'items.orderItem.product', 'images', 'histories']);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
