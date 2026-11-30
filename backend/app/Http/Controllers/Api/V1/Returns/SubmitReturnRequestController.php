<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\ReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SubmitReturnRequestController extends Controller
{
    public function __invoke(
        Request $request,
        ReturnRequest $returnRequest,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        $user = $request->user();

        if ($returnRequest->user_id !== $user->id) {
            abort(403, 'You do not have permission to access this return request.');
        }

        if ($returnRequest->status !== ReturnStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => ['This return request has already been submitted.'],
            ]);
        }

        $returnRequest->loadMissing(['items', 'images']);

        if ($returnRequest->items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => ['A return request must include at least one item.'],
            ]);
        }

        $requiresEvidence = $returnRequest->items->contains(fn ($item) => $item->reason_code?->requiresEvidence());
        if ($requiresEvidence && $returnRequest->images->isEmpty()) {
            throw ValidationException::withMessages([
                'images' => ['At least one image is required for defect or discrepancy return reasons.'],
            ]);
        }

        $transitionAction->execute(
            returnRequest: $returnRequest,
            to: ReturnStatus::Requested,
            actorType: 'customer',
            actorId: $user->id,
            note: 'Return request submitted by customer'
        );

        $returnRequest->update([
            'requested_at' => now(),
        ]);

        event(new \App\Events\Returns\ReturnRequested($returnRequest));

        $returnRequest->load(['items.orderItem.product', 'images', 'histories', 'order']);

        return (new ReturnRequestResource($returnRequest))
            ->response()
            ->setStatusCode(200);
    }
}
