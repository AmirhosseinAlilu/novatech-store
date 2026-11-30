<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Http\Controllers\Controller;
use App\Models\Orders\Order;
use App\Services\Returns\ReturnEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowReturnEligibilityController extends Controller
{
    public function __invoke(
        Request $request,
        Order $order,
        ReturnEligibilityService $eligibilityService
    ): JsonResponse {
        if ($order->user_id !== $request->user()->id) {
            abort(403, 'You do not have permission to access this order.');
        }

        $eligibility = $eligibilityService->checkOrderEligibility($order);

        return response()->json([
            'data' => $eligibility,
        ]);
    }
}
