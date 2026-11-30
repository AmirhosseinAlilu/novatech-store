<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ResetUserPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/reset-password
 *
 * Public, and it does not sign the user in: completing a reset and starting a
 * session are separate decisions. The SPA sends them to the login screen, so a
 * user who resets on a shared computer leaves no live session behind.
 */
final class ResetPasswordController extends Controller
{
    public function __invoke(ResetPasswordRequest $request, ResetUserPassword $resetUserPassword): JsonResponse
    {
        $resetUserPassword->execute($request->validated());

        return ApiResponse::success([
            'message' => 'Your password has been reset. You can now sign in.',
        ]);
    }
}
