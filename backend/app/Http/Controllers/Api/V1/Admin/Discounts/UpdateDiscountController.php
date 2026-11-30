<?php

namespace App\Http\Controllers\Api\V1\Admin\Discounts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Discounts\StoreDiscountRequest;
use App\Http\Resources\Admin\AdminDiscountResource;
use App\Models\Discount;
use App\Services\Admin\AdminDiscountService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT/PATCH /api/v1/admin/discounts/{discount}
 *
 * Update a campaign. The same shape as create — a field that was not sent is
 * left alone, and `applicable_items` replaces the whole target set when sent.
 */
final class UpdateDiscountController extends Controller
{
    public function __invoke(StoreDiscountRequest $request, Discount $discount, AdminDiscountService $service): JsonResponse
    {
        $updated = $service->update($discount, $request->validated(), $request->user()->id);

        return ApiResponse::success(
            new AdminDiscountResource($updated->load('items.applicable')),
        );
    }
}
