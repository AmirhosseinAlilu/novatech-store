<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\ReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListReturnRequestsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = ReturnRequest::where('user_id', $user->id)
            ->with(['order', 'items.orderItem.product', 'images'])
            ->withCount('items')
            ->latest();

        if ($request->filled('status')) {
            $status = ReturnStatus::tryFrom((string) $request->input('status'));
            if ($status !== null) {
                $query->where('status', $status);
            }
        }

        $returns = $query->paginate(15);

        return ReturnRequestResource::collection($returns)->response();
    }
}
