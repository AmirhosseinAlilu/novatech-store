<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Admin\Catalog\ListAdminProducts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\ListAdminProductsRequest;
use App\Http\Resources\Admin\AdminProductListResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/products
 *
 * The management listing — every product across the lifecycle, with the
 * aggregates a product manager scans for (variant count, total stock). The
 * public catalog's visibility rules do not apply here: drafts and archived
 * rows are exactly what the manager comes to see.
 */
final class ListProductsController extends Controller
{
    public function __invoke(ListAdminProductsRequest $request, ListAdminProducts $list): JsonResponse
    {
        $filters = $request->validated();
        $filters['with_trashed'] = $request->boolean('with_trashed');

        $paginator = $list->execute($filters);

        return ApiResponse::success(
            AdminProductListResource::collection($paginator->items()),
            ApiResponse::paginationMeta($paginator),
        );
    }
}
