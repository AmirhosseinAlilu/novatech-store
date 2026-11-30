<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowReturnController extends Controller
{
    public function __invoke(Request $request, ReturnRequest $returnRequest): JsonResponse
    {
        abort_unless($request->user()->hasPermission('returns.view'), 403, 'You do not have permission to view this return request.');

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
