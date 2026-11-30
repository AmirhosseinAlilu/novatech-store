<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\RequestPhoneOtpRequest;
use App\Models\Messaging\OtpChallenge;
use App\Models\User;
use App\Services\Messaging\MessagingHasher;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class RequestPhoneOtpController extends Controller
{
    public function __invoke(
        RequestPhoneOtpRequest $request,
        MessagingHasher $hasher,
        SmsSender $smsSender
    ): JsonResponse {
        $user = $request->user();
        $purpose = (string) $request->input('purpose', 'phone_new');

        if ($purpose === 'phone_old') {
            if (! $user->hasVerifiedPhone()) {
                return ApiResponse::error('phone_missing', 'Your account does not have a verified phone number.', 422);
            }
            $phone = PhoneNumber::parse($user->verified_phone);
        } else {
            $phone = PhoneNumber::parse($request->input('phone'));
            if (! $phone) {
                return ApiResponse::error('invalid_phone', 'Please enter a valid phone number.', 422, 'phone');
            }

            // Uniqueness check: reject if another user has this phone
            $exists = User::whereIn('verified_phone', [$phone->e164(), $phone->national()])
                ->where('id', '!=', $user->id)
                ->exists();

            if ($exists) {
                return ApiResponse::error('phone_taken', 'This phone number is already registered to another account.', 422, 'phone');
            }
        }

        $secret = (string) config('messaging.hash_key', config('app.key'));
        $phoneHash = $phone->hash($secret);
        $ipHash = hash('sha256', (string) $request->ip() . (string) config('app.key'));

        // Check 15-minute lockout
        $lockoutKey = "otp_lockout:{$phoneHash}";
        if (Cache::has($lockoutKey) || RateLimiter::tooManyAttempts($lockoutKey, 1)) {
            $seconds = RateLimiter::availableIn($lockoutKey) ?: 900;
            $response = ApiResponse::error('too_many_requests', 'Too many failed attempts. Please try again later.', 429);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }

        // Rate limits
        $phoneHrKey = "otp_req_phone_hr:{$phoneHash}";
        if (RateLimiter::tooManyAttempts($phoneHrKey, 5)) {
            $seconds = RateLimiter::availableIn($phoneHrKey);
            $response = ApiResponse::error('too_many_requests', 'Too many requests. Please try again later.', 429);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }

        $ipHrKey = "otp_req_ip_hr:{$ipHash}";
        if (RateLimiter::tooManyAttempts($ipHrKey, 20)) {
            $seconds = RateLimiter::availableIn($ipHrKey);
            $response = ApiResponse::error('too_many_requests', 'Too many requests. Please try again later.', 429);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }

        // Check SMS pipeline
        if (! $smsSender->isAvailable('otp')) {
            return ApiResponse::error('sms_unavailable', 'SMS service is currently unavailable. Please try again later.', 503);
        }

        // Invalidate previous challenges for this user and purpose
        OtpChallenge::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        RateLimiter::hit($phoneHrKey, 3600);
        RateLimiter::hit($ipHrKey, 3600);

        // Generate 6-digit code
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challengeId = (string) Str::uuid();
        $codeHash = $hasher->hashOtp($challengeId, $phoneHash, $code);
        $ttl = (int) config('messaging.otp.ttl_seconds', 120);

        $challenge = OtpChallenge::create([
            'id' => $challengeId,
            'purpose' => $purpose,
            'user_id' => $user->id,
            'phone_hash' => $phoneHash,
            'phone_masked' => $phone->masked(),
            'code_hash' => $codeHash,
            'attempts' => 0,
            'expires_at' => now()->addSeconds($ttl),
            'ip_hash' => $ipHash,
        ]);

        Cache::put("otp_phone:{$challenge->id}", $phone->national(), now()->addMinutes(10));
        if (! app()->environment('production') || (bool) config('shop.demo_mode')) {
            Cache::put("e2e:last_otp:{$phoneHash}", $code, now()->addMinutes(10));
        }

        // Dispatch SMS
        $smsSender->dispatch(
            purpose: 'otp',
            recipient: $phone,
            template: 'auth_otp',
            params: ['code' => $code],
            options: ['challenge_id' => $challenge->id, 'user_id' => $user->id]
        );

        return ApiResponse::success([
            'challenge_id' => $challenge->id,
            'expires_in' => $ttl,
            'resend_after' => (int) config('messaging.otp.resend_delay_seconds', 120),
        ], [], 202);
    }
}
