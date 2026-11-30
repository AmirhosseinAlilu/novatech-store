<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CloseReturnController extends Controller
{
    public function __invoke(
        Request $request,
        ReturnRequest $returnRequest,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        abort_unless($request->user()->hasPermission('returns.process'), 403, 'You do not have permission to close return requests.');

        $note = $request->input('note', 'Return request closed.');

        $transitionAction->execute(
            returnRequest: $returnRequest,
            to: ReturnStatus::ClosedNoRefund,
            actorType: 'admin',
            actorId: $request->user()->id,
            note: $note
        );

        $returnRequest->update([
            'closed_at' => now(),
        ]);

        $returnRequest->loadMissing(['order', 'user', 'items.orderItem.product', 'images', 'histories']);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
