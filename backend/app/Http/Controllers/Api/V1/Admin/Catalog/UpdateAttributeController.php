<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateAttribute;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateAttributeRequest;
use App\Http\Resources\AttributeResource;
use App\Models\Attribute;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/attributes/{attribute}
 *
 * 200 with the updated attribute, its values loaded.
 */
final class UpdateAttributeController extends Controller
{
    public function __invoke(UpdateAttributeRequest $request, Attribute $attribute, UpdateAttribute $updateAttribute): JsonResponse
    {
        $attribute = $updateAttribute->execute($attribute, $request->validated());
        $attribute->load('values');

        return ApiResponse::success(new AttributeResource($attribute));
    }
}
