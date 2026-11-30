<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateCredentialsRequest;
use App\Http\Resources\UserResource;
use App\Models\Messaging\OtpChallenge;
use App\Models\User;
use App\Services\Messaging\MessagingHasher;
use App\Support\ApiResponse;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class UpdateCredentialsController extends Controller
{
    public function __invoke(
        UpdateCredentialsRequest $request,
        MessagingHasher $hasher
    ): JsonResponse {
        $user = $request->user();

        // 0. Name update logic
        if ($request->filled('name')) {
            $user->name = trim((string) $request->input('name'));
        }

        // 1. Password update logic
        if ($request->filled('password')) {
            $newPassword = (string) $request->input('password');

            if (! empty($user->password)) {
                // User already has a password: requires current_password verification
                if (! $request->filled('current_password') || ! Hash::check((string) $request->input('current_password'), $user->password)) {
                    return ApiResponse::error('invalid_password', 'The current password is incorrect.', 422, 'current_password');
                }
            } else {
                // User has no password (OTP-only registration): requires fresh OTP verification
                $challengeId = (string) $request->input('challenge_id');
                $code = trim((string) $request->input('code'));

                if (empty($challengeId) || empty($code)) {
                    return ApiResponse::error(
                        'otp_verification_required',
                        'SMS verification code confirmation is required to set a password.',
                        422
                    );
                }

                $challenge = OtpChallenge::where('id', $challengeId)
                    ->where('user_id', $user->id)
                    ->whereNull('consumed_at')
                    ->first();

                if (! $challenge || $challenge->isExpired()) {
                    return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422, 'code');
                }

                $rawCode = TextNormalizer::digitsToLatin($code);

                if (! $hasher->verifyOtp($challenge->id, $challenge->phone_hash, $rawCode, $challenge->code_hash)) {
                    $challenge->increment('attempts');
                    return ApiResponse::error('invalid_code', 'The verification code is incorrect.', 422, 'code');
                }

                $challenge->update(['consumed_at' => now()]);
            }

            $user->password = Hash::make($newPassword);
        }

        // 2. Email update logic
        if ($request->filled('email')) {
            $normalizedEmail = Str::lower(trim((string) $request->input('email')));

            if ($normalizedEmail !== $user->email) {
                $taken = User::where('email', $normalizedEmail)
                    ->where('id', '!=', $user->id)
                    ->exists();

                if ($taken) {
                    return ApiResponse::error('email_taken', 'This email address is already registered.', 422, 'email');
                }

                $user->email = $normalizedEmail;
                $user->email_verified_at = null;
            }
        }

        $user->save();

        return ApiResponse::success(new UserResource($user));
    }
}
