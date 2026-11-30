<?php

namespace App\Http\Controllers\Api\V1\StockAlerts;

use App\Http\Controllers\Controller;
use App\Models\Messaging\StockAlert;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DestroyStockAlertController extends Controller
{
    public function __invoke(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $alert = StockAlert::query()
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $alert) {
            return ApiResponse::error('NOT_FOUND', 'Stock alert not found.', 404);
        }

        $alert->update(['status' => 'cancelled']);

        return ApiResponse::success([
            'id' => $alert->id,
            'status' => 'cancelled',
        ], ['message' => 'Stock alert cancelled.']);
    }
}
