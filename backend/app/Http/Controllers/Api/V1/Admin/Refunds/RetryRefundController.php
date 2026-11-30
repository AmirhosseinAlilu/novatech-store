<?php

namespace App\Http\Controllers\Api\V1\Admin\Refunds;

use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\RefundResource;
use App\Models\Returns\Refund;
use App\Services\Returns\RefundExecutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RetryRefundController extends Controller
{
    public function __invoke(
        Request $request,
        Refund $refund,
        RefundExecutor $executor
    ): JsonResponse {
        $user = $request->user();
        if (! $user?->hasPermission('returns.refund')) {
            abort(403, 'You do not have permission to issue refunds.');
        }

        $executor->execute($refund, $user);

        return (new RefundResource($refund->fresh()))->response();
    }
}
