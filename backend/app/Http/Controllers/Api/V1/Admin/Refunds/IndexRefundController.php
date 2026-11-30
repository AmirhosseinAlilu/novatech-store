<?php

namespace App\Http\Controllers\Api\V1\Admin\Refunds;

use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\RefundResource;
use App\Models\Returns\Refund;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IndexRefundController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! ($user?->hasPermission('refunds.view') || $user?->hasPermission('returns.view'))) {
            abort(403, 'You do not have permission to view refund transactions.');
        }

        $query = Refund::query()->with(['order', 'returnRequest'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('gateway_reference', 'like', "%{$search}%")
                    ->orWhere('external_reference', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('number', 'like', "%{$search}%"))
                    ->orWhereHas('returnRequest', fn ($rq) => $rq->where('number', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));
        $refunds = $query->paginate($perPage);

        return RefundResource::collection($refunds)->response();
    }
}
