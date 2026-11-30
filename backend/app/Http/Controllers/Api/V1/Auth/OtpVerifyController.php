<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\IssueAuthSession;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\OtpVerifyCodeRequest;
use App\Http\Resources\UserResource;
use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use App\Models\User;
use App\Services\Messaging\MessagingHasher;
use App\Services\Messaging\PhoneNumber;
use App\Support\ApiResponse;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

final class OtpVerifyController extends Controller
{
    public function __invoke(
        OtpVerifyCodeRequest $request,
        MessagingHasher $hasher,
        IssueAuthSession $issueAuthSession
    ): JsonResponse {
        if (! in_array('otp', config('auth.methods', ['password', 'otp']), true)) {
            return ApiResponse::error('auth_method_disabled', 'SMS OTP sign-in is currently disabled.', 403);
        }

        $challengeId = (string) ($request->input('challenge_id') ?? $request->input('session_id'));
        $code = TextNormalizer::digitsToLatin(trim((string) $request->input('code')));

        $result = DB::transaction(function () use ($challengeId, $code, $request, $hasher, $issueAuthSession) {
            $challenge = OtpChallenge::where('id', $challengeId)->lockForUpdate()->first();

            // Timing equalization if challenge does not exist
            if (! $challenge) {
                $hasher->verifyOtp('dummy', 'dummy', $code, $hasher->dummyHash());
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
            }

            // If already consumed or expired
            if ($challenge->isConsumed() || $challenge->isExpired()) {
                $hasher->verifyOtp($challenge->id, $challenge->phone_hash, $code, $challenge->code_hash);
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
            }

            // Check lockout
            $lockoutKey = "otp_lockout:{$challenge->phone_hash}";
            if (Cache::has($lockoutKey) || RateLimiter::tooManyAttempts($lockoutKey, 1)) {
                $hasher->verifyOtp($challenge->id, $challenge->phone_hash, $code, $challenge->code_hash);
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
            }

            // Check max attempts
            if ($challenge->attempts >= 5) {
                $challenge->update(['consumed_at' => now()]);
                Cache::put($lockoutKey, true, now()->addMinutes(15));
                RateLimiter::hit($lockoutKey, 15 * 60);

                Log::channel('security')->warning('OTP challenge burned due to max attempts exceeded', [
                    'challenge_id' => $challenge->id,
                    'phone_hash' => $challenge->phone_hash,
                ]);

                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
            }

            // Verify code hash
            $isValid = $hasher->verifyOtp($challenge->id, $challenge->phone_hash, $code, $challenge->code_hash);

            if (! $isValid) {
                $newAttempts = $challenge->attempts + 1;
                $challenge->update(['attempts' => $newAttempts]);

                if ($newAttempts >= 5) {
                    $challenge->update(['consumed_at' => now()]);
                    Cache::put($lockoutKey, true, now()->addMinutes(15));
                    RateLimiter::hit($lockoutKey, 15 * 60);

                    Log::channel('security')->warning('OTP challenge burned due to max attempts reached', [
                        'challenge_id' => $challenge->id,
                        'phone_hash' => $challenge->phone_hash,
                    ]);
                }

                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
            }

            // Atomic consumption
            $affected = OtpChallenge::where('id', $challenge->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            if ($affected !== 1) {
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
            }

            // Find or create user
            $phoneStr = Cache::get("otp_phone:{$challenge->id}");

            if (! $phoneStr) {
                $phoneMeta = SmsMessage::where('recipient_hash', $challenge->phone_hash)->latest()->value('params_meta');
                $phoneStr = $phoneMeta['raw_receptor'] ?? null;
            }

            if (! $phoneStr && $request->filled('phone')) {
                $phoneStr = $request->input('phone');
            }

            $phoneObj = $phoneStr ? PhoneNumber::parse($phoneStr) : null;

            $user = null;
            if ($challenge->user_id) {
                $user = User::find($challenge->user_id);
            }
            if (! $user && $phoneObj) {
                $user = User::whereIn('verified_phone', [$phoneObj->e164(), $phoneObj->national()])->first();
            }

            $isNewUser = false;

            if ($user) {
                if (! $user->is_active) {
                    // Anti-enumeration: do not distinguish deactivated user
                    return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422);
                }

                if (! $user->phone_verified_at) {
                    $user->forceFill(['phone_verified_at' => now()])->save();
                }
            } else {
                $isNewUser = true;

                $user = new User();
                $user->forceFill([
                    'name' => 'Customer',
                    'verified_phone' => $phoneObj?->national() ?? $phoneStr,
                    'phone_verified_at' => now(),
                    'role' => UserRole::Customer,
                    'email' => null,
                    'password' => null,
                    'is_active' => true,
                ]);
                $user->save();
            }

            // Clear rate limits for this phone
            RateLimiter::clear("otp_req_phone_hr:{$challenge->phone_hash}");
            RateLimiter::clear("otp_req_phone_day:{$challenge->phone_hash}");
            RateLimiter::clear($lockoutKey);
            Cache::forget($lockoutKey);

            // Issue authenticated session
            $issueAuthSession->execute(
                $user,
                $request,
                remember: true,
                securityContext: [
                    'method' => 'otp',
                    'challenge_id' => $challenge->id,
                    'is_new_user' => $isNewUser,
                ]
            );

            return ApiResponse::success([
                'user' => new UserResource($user),
                'is_new_user' => $isNewUser,
            ]);
        });

        return $result;
    }
}
