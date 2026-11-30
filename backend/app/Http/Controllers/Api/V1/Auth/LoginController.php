<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\LoginUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/login
 *
 * 200, not 201: logging in creates a session, not a resource. The session
 * cookie comes back with the response, so the SPA is signed in immediately.
 */
final class LoginController extends Controller
{
    public function __invoke(LoginRequest $request, LoginUser $loginUser): JsonResponse
    {
        $user = $loginUser->execute($request->validated(), $request);

        return ApiResponse::success(new UserResource($user));
    }
}
