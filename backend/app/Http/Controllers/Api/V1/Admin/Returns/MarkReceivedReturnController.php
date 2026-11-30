<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Returns\MarkReceivedReturnRequest;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;

final class MarkReceivedReturnController extends Controller
{
    public function __invoke(
        MarkReceivedReturnRequest $request,
        ReturnRequest $returnRequest,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        $user = $request->user();
        $note = $request->input('note', 'Returned parcel received by warehouse.');

        $transitionAction->execute(
            returnRequest: $returnRequest,
            to: ReturnStatus::Received,
            actorType: 'admin',
            actorId: $user->id,
            note: $note
        );

        $returnRequest->update([
            'received_at' => now(),
        ]);

        if ($customer = $returnRequest->user) {
            $customer->notify(new \App\Notifications\Returns\ReturnReceivedNotification($returnRequest));
        }

        $returnRequest->loadMissing(['order', 'user', 'items.orderItem.product', 'images', 'histories']);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
