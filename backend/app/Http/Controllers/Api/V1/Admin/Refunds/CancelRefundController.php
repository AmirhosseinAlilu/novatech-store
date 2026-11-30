<?php

namespace App\Http\Controllers\Api\V1\Admin\Refunds;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Refunds\CancelRefundRequest;
use App\Http\Resources\Returns\RefundResource;
use App\Models\Returns\Refund;
use App\Services\Returns\RefundLedger;
use Illuminate\Http\JsonResponse;

final class CancelRefundController extends Controller
{
    public function __invoke(
        CancelRefundRequest $request,
        Refund $refund,
        RefundLedger $ledger
    ): JsonResponse {
        $ledger->cancel($refund, (string) $request->input('reason'));

        return (new RefundResource($refund->fresh()))->response();
    }
}
