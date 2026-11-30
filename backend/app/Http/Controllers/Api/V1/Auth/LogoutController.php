<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\LogoutUser;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/auth/logout
 *
 * 200 with `data: null`. A 204 would break the envelope, which every response
 * carries (docs/api/overview.md).
 */
final class LogoutController extends Controller
{
    public function __invoke(Request $request, LogoutUser $logoutUser): JsonResponse
    {
        $logoutUser->execute($request);

        return ApiResponse::success(null);
    }
}
