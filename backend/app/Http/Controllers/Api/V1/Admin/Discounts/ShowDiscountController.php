<?php

namespace App\Http\Controllers\Api\V1\Admin\Discounts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminDiscountResource;
use App\Models\Discount;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/discounts/{discount}
 *
 * The management detail — full campaign state with items resolved to labels.
 */
final class ShowDiscountController extends Controller
{
    public function __invoke(Discount $discount): JsonResponse
    {
        return ApiResponse::success(
            new AdminDiscountResource($discount->load('items.applicable')),
        );
    }
}
