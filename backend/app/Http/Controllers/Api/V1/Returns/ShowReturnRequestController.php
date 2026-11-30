<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\ReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowReturnRequestController extends Controller
{
    public function __invoke(Request $request, ReturnRequest $returnRequest): JsonResponse
    {
        $user = $request->user();

        if ($returnRequest->user_id !== $user->id) {
            abort(403, 'You do not have permission to access this return request.');
        }

        $returnRequest->loadMissing([
            'order',
            'items.orderItem.product',
            'images',
            'histories',
            'refund',
        ]);

        return (new ReturnRequestResource($returnRequest))->response();
    }
}
