<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\CreateAttribute;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreAttributeRequest;
use App\Http\Resources\AttributeResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/attributes
 *
 * 201 with the new attribute, its values loaded.
 */
final class StoreAttributeController extends Controller
{
    public function __invoke(StoreAttributeRequest $request, CreateAttribute $createAttribute): JsonResponse
    {
        $attribute = $createAttribute->execute($request->validated());
        $attribute->load('values');

        return ApiResponse::created(new AttributeResource($attribute));
    }
}
