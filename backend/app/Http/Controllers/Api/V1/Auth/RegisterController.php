<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/register
 *
 * 201 with the new customer, and a session cookie: the SPA is signed in as soon
 * as registration succeeds, so it never has to call login afterwards.
 */
final class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        $user = $registerUser->execute($request->validated(), $request);

        return ApiResponse::created(new UserResource($user));
    }
}
