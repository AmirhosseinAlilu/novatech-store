<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IndexReturnController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('returns.view'), 403, 'You do not have permission to view return requests.');

        $counts = [
            'all' => ReturnRequest::count(),
            'requested' => ReturnRequest::where('status', ReturnStatus::Requested)->count(),
            'approved' => ReturnRequest::where('status', ReturnStatus::Approved)->count(),
            'received' => ReturnRequest::where('status', ReturnStatus::Received)->count(),
            'refund_pending' => ReturnRequest::where('status', ReturnStatus::RefundPending)->count(),
            'completed' => ReturnRequest::where('status', ReturnStatus::Completed)->count(),
            'rejected' => ReturnRequest::where('status', ReturnStatus::Rejected)->count(),
            'cancelled' => ReturnRequest::where('status', ReturnStatus::Cancelled)->count(),
        ];

        $query = ReturnRequest::query()
            ->with(['order', 'user', 'items.orderItem.product'])
            ->withCount('items')
            ->latest();

        if ($request->filled('status')) {
            $status = ReturnStatus::tryFrom((string) $request->input('status'));
            if ($status !== null) {
                $query->where('status', $status);
            }
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search): void {
                $q->where('number', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('number', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('verified_phone', 'like', "%{$search}%"));
            });
        }

        if ($request->boolean('stale')) {
            $query->where(function ($q): void {
                $q->where(function ($sq): void {
                    $sq->where('status', ReturnStatus::Approved)
                        ->whereNull('customer_shipped_at')
                        ->where('approved_at', '<', now()->subDays(7));
                })->orWhere(function ($rq): void {
                    $rq->where('status', ReturnStatus::Received)
                        ->where('received_at', '<', now()->subDays(3));
                });
            });
        }

        $returns = $query->paginate(15);

        return AdminReturnRequestResource::collection($returns)
            ->additional(['meta' => ['counts' => $counts]])
            ->response();
    }
}
