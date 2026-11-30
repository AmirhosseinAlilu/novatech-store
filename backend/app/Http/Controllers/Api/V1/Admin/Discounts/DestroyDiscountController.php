<?php

namespace App\Http\Controllers\Api\V1\Admin\Discounts;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Services\Admin\AdminDiscountService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/admin/discounts/{discount}
 *
 * Deactivate rather than delete: a campaign a customer used is history, not
 * a row to remove. `is_active` goes false inside a transaction and the audit
 * records who flipped it.
 */
final class DestroyDiscountController extends Controller
{
    public function __invoke(Request $request, Discount $discount, AdminDiscountService $service): JsonResponse
    {
        $service->deactivate($discount, $request->user()->id);

        return ApiResponse::success(['id' => $discount->id, 'is_active' => false]);
    }
}
