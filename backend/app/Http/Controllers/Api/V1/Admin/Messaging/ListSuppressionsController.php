<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Messaging\MessageSuppression;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListSuppressionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = MessageSuppression::query()->latest('id');

        if ($request->filled('channel')) {
            $query->where('channel', $request->input('channel'));
        }

        $perPage = min((int) $request->input('per_page', 20), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::success($paginator);
    }
}
