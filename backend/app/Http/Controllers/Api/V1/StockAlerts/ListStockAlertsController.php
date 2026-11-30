<?php

namespace App\Http\Controllers\Api\V1\StockAlerts;

use App\Http\Controllers\Controller;
use App\Models\Messaging\StockAlert;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListStockAlertsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $alerts = StockAlert::query()
            ->where('user_id', $user->id)
            ->with(['product:id,name,slug', 'variant:id,sku,price_cents,stock'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (StockAlert $alert) => [
                'id' => $alert->id,
                'product_id' => $alert->product_id,
                'product_name' => $alert->product?->name,
                'product_slug' => $alert->product?->slug,
                'variant_id' => $alert->variant_id,
                'phone_masked' => $alert->phone_masked,
                'status' => $alert->isExpired() ? 'expired' : $alert->status,
                'notified_at' => $alert->notified_at?->toIso8601String(),
                'expires_at' => $alert->expires_at->toIso8601String(),
                'created_at' => $alert->created_at->toIso8601String(),
            ]);

        return ApiResponse::success($alerts);
    }
}
