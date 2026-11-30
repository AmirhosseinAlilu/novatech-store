<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Returns\AdminNoteReturnRequest;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;

final class AdminNoteReturnController extends Controller
{
    public function __invoke(
        AdminNoteReturnRequest $request,
        ReturnRequest $returnRequest
    ): JsonResponse {
        $returnRequest->update([
            'admin_note' => $request->input('note'),
        ]);

        $returnRequest->loadMissing(['order', 'user', 'items.orderItem.product', 'images', 'histories']);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
