<?php

namespace App\Http\Controllers\Api\V1\Admin\Discounts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Discounts\StoreDiscountRequest;
use App\Http\Resources\Admin\AdminDiscountResource;
use App\Services\Admin\AdminDiscountService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/discounts
 *
 * Create a campaign. `code` is optional — the service generates one when the
 * manager leaves it blank, so a campaign always has a stable reference.
 * `applicable_items` is the narrowing: empty means storewide.
 */
final class StoreDiscountController extends Controller
{
    public function __invoke(StoreDiscountRequest $request, AdminDiscountService $service): JsonResponse
    {
        $discount = $service->create(
            $request->validated(),
            $request->user()->id,
        );

        return ApiResponse::created(
            new AdminDiscountResource($discount->load('items.applicable')),
        );
    }
}
