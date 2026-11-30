<?php

namespace App\Http\Controllers\Api\V1\Admin\Refunds;

use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\RefundResource;
use App\Models\Returns\Refund;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowRefundController extends Controller
{
    public function __invoke(Request $request, Refund $refund): JsonResponse
    {
        $user = $request->user();
        if (! ($user?->hasPermission('refunds.view') || $user?->hasPermission('returns.view'))) {
            abort(403, 'You do not have permission to view refund transactions.');
        }

        $refund->loadMissing(['order', 'returnRequest']);

        return (new RefundResource($refund))->response();
    }
}
