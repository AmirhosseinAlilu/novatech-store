<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use App\Services\Returns\RefundExecutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ExecuteReturnRefundController extends Controller
{
    public function __invoke(
        Request $request,
        ReturnRequest $returnRequest,
        RefundExecutor $executor
    ): JsonResponse {
        $user = $request->user();
        if (! $user?->hasPermission('returns.refund')) {
            abort(403, 'You do not have permission to issue refunds.');
        }

        $refund = $returnRequest->refund()
            ->whereIn('status', [
                RefundStatus::Pending,
                RefundStatus::ManualPending,
                RefundStatus::Failed,
            ])
            ->latest()
            ->first();

        if ($refund !== null) {
            $executor->execute($refund, $user);
        }

        $returnRequest->refresh();
        $returnRequest->loadMissing([
            'order',
            'user',
            'items.orderItem.product',
            'images',
            'histories',
            'refund',
        ]);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
