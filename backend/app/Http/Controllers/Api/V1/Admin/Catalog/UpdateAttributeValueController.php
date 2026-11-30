<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateAttributeValue;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateAttributeValueRequest;
use App\Http\Resources\AttributeValueResource;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/attributes/{attribute}/values/{value}
 *
 * 200 with the updated attribute value.
 */
final class UpdateAttributeValueController extends Controller
{
    public function __invoke(UpdateAttributeValueRequest $request, Attribute $attribute, AttributeValue $value, UpdateAttributeValue $updateAttributeValue): JsonResponse
    {
        return ApiResponse::success(new AttributeValueResource($updateAttributeValue->execute($value, $request->validated())));
    }
}
