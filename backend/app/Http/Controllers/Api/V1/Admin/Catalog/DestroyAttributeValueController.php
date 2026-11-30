<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteAttributeValue;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/attributes/{attribute}/values/{value}
 *
 * 200 with null data once the attribute value is gone.
 */
final class DestroyAttributeValueController extends Controller
{
    public function __invoke(Attribute $attribute, AttributeValue $value, DeleteAttributeValue $deleteAttributeValue): JsonResponse
    {
        $deleteAttributeValue->execute($value);

        return ApiResponse::success(null);
    }
}
