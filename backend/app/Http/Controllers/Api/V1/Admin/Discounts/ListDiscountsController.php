<?php

namespace App\Http\Controllers\Api\V1\Admin\Discounts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminDiscountResource;
use App\Services\Admin\AdminDiscountService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/admin/discounts
 *
 * The management list — campaigns across every state, with the items resolved
 * to labels. Filters narrow to what a manager types: a code prefix, a type,
 * or one of the three lifecycle states.
 */
final class ListDiscountsController extends Controller
{
    public function __invoke(Request $request, AdminDiscountService $service): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:64'],
            'type' => ['sometimes', 'string', 'in:percentage,fixed'],
            'status' => ['sometimes', 'string', 'in:active,expired,upcoming'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $service->list($validated);

        return ApiResponse::success(
            AdminDiscountResource::collection($paginator->items()),
            ApiResponse::paginationMeta($paginator),
        );
    }
}
