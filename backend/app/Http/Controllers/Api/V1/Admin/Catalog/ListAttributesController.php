<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttributeResource;
use App\Models\Attribute;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/attributes
 *
 * The admin's attribute dictionary — axes and their allowed values. Same shape
 * as the public dictionary endpoint; the values load eager so a variant editor
 * can render the axes without a second request per row.
 */
final class ListAttributesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $attributes = Attribute::query()
            ->with('values')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(AttributeResource::collection($attributes));
    }
}
