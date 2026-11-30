<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteAttribute;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/attributes/{attribute}
 *
 * 200 with null data once the attribute is gone.
 */
final class DestroyAttributeController extends Controller
{
    public function __invoke(Attribute $attribute, DeleteAttribute $deleteAttribute): JsonResponse
    {
        $deleteAttribute->execute($attribute);

        return ApiResponse::success(null);
    }
}
