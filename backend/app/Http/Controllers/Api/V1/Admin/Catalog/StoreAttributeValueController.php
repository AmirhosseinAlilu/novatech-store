<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\CreateAttributeValue;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreAttributeValueRequest;
use App\Http\Resources\AttributeValueResource;
use App\Models\Attribute;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/attributes/{attribute}/values
 *
 * 201 with the new attribute value.
 */
final class StoreAttributeValueController extends Controller
{
    public function __invoke(StoreAttributeValueRequest $request, Attribute $attribute, CreateAttributeValue $createAttributeValue): JsonResponse
    {
        return ApiResponse::created(new AttributeValueResource($createAttributeValue->execute($attribute, $request->validated())));
    }
}
