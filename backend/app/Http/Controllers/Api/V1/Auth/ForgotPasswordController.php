<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SendPasswordResetLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/forgot-password
 *
 * Always 200 with the same body, whatever happened behind it: whether the
 * address exists, and whether the broker's 60-second throttle refused to send
 * again. Anything else would let a caller enumerate accounts. The message is
 * worded so it is honest about that ("if an account exists").
 */
final class ForgotPasswordController extends Controller
{
    public function __invoke(ForgotPasswordRequest $request, SendPasswordResetLink $sendResetLink): JsonResponse
    {
        $sendResetLink->execute($request->validated('email'));

        return ApiResponse::success([
            'message' => 'If an account exists for that email address, a password reset link has been sent.',
        ]);
    }
}
