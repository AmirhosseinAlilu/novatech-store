<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ChangeUserPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/auth/password
 *
 * The caller stays signed in on this device; every other device is signed out
 * on its next request by Sanctum's AuthenticateSession. See ChangeUserPassword
 * and docs/architecture/backend.md.
 */
final class ChangePasswordController extends Controller
{
    public function __invoke(ChangePasswordRequest $request, ChangeUserPassword $changeUserPassword): JsonResponse
    {
        $changeUserPassword->execute($request->user(), $request->validated('password'));

        return ApiResponse::success([
            'message' => 'Your password has been changed.',
        ]);
    }
}
