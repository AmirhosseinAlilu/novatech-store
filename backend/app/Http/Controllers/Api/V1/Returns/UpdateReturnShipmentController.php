<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Returns\UpdateReturnShipmentRequest;
use App\Http\Resources\Returns\ReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class UpdateReturnShipmentController extends Controller
{
    public function __invoke(
        UpdateReturnShipmentRequest $request,
        ReturnRequest $returnRequest
    ): JsonResponse {
        $user = $request->user();

        if ($returnRequest->user_id !== $user->id) {
            abort(403, 'You do not have permission to access this return request.');
        }

        if ($returnRequest->status !== ReturnStatus::Approved) {
            throw ValidationException::withMessages([
                'status' => ['Shipment tracking details can only be submitted for approved return requests.'],
            ]);
        }

        $returnRequest->update([
            'return_carrier' => $request->input('carrier'),
            'return_tracking_code' => $request->input('tracking_code'),
            'customer_shipped_at' => now(),
        ]);

        $returnRequest->loadMissing(['order', 'items.orderItem.product', 'images', 'histories']);

        return (new ReturnRequestResource($returnRequest))->response();
    }
}
