<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\OtpRequestCodeRequest;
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

final class OtpRequestController extends Controller
{
    public function __invoke(
        OtpRequestCodeRequest $request,
        MessagingHasher $hasher,
        SmsSender $smsSender
    ): JsonResponse {
        if (! in_array('otp', config('auth.methods', ['password', 'otp']), true)) {
            return ApiResponse::error('auth_method_disabled', 'SMS OTP sign-in is currently disabled.', 403);
        }

        $phone = PhoneNumber::parse($request->input('phone'));
        if (! $phone) {
            return ApiResponse::error('invalid_phone', 'Please enter a valid phone number.', 422);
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

        // 1. Phone hour limit (5 / hr)
        $phoneHrKey = "otp_req_phone_hr:{$phoneHash}";
        if (RateLimiter::tooManyAttempts($phoneHrKey, 5)) {
            $seconds = RateLimiter::availableIn($phoneHrKey);
            $response = ApiResponse::error('too_many_requests', 'Too many requests. Please try again later.', 429);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }

        // 2. Phone day limit (10 / day)
        $phoneDayKey = "otp_req_phone_day:{$phoneHash}";
        if (RateLimiter::tooManyAttempts($phoneDayKey, 10)) {
            $seconds = RateLimiter::availableIn($phoneDayKey);
            $response = ApiResponse::error('too_many_requests', 'Too many requests. Please try again later.', 429);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }

        // 3. IP hour limit (20 / hr)
        $ipHrKey = "otp_req_ip_hr:{$ipHash}";
        if (RateLimiter::tooManyAttempts($ipHrKey, 20)) {
            $seconds = RateLimiter::availableIn($ipHrKey);
            $response = ApiResponse::error('too_many_requests', 'Too many requests. Please try again later.', 429);
            $response->headers->set('Retry-After', (string) $seconds);
            return $response;
        }

        // Check SMS availability and budget
        if (! $smsSender->isAvailable('otp')) {
            return ApiResponse::error('sms_unavailable', 'SMS service is currently unavailable. Please try again later.', 503);
        }

        // Invalidate previous unconsumed challenges for same phone hash
        OtpChallenge::where('phone_hash', $phoneHash)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        // Hit rate limiters
        RateLimiter::hit($phoneHrKey, 3600);
        RateLimiter::hit($phoneDayKey, 86400);
        RateLimiter::hit($ipHrKey, 3600);

        // Generate 6-digit CSPRNG code
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challengeId = (string) Str::uuid();
        $codeHash = $hasher->hashOtp($challengeId, $phoneHash, $code);

        $existingUser = User::whereIn('verified_phone', [$phone->e164(), $phone->national()])->first();
        $ttl = (int) config('messaging.otp.ttl_seconds', 120);

        $challenge = OtpChallenge::create([
            'id' => $challengeId,
            'purpose' => 'auth',
            'user_id' => $existingUser?->id,
            'phone_hash' => $phoneHash,
            'phone_masked' => $phone->masked(),
            'code_hash' => $codeHash,
            'attempts' => 0,
            'expires_at' => now()->addSeconds($ttl),
            'ip_hash' => $ipHash,
        ]);

        // Keep phone in memory/cache for verify step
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
            options: ['challenge_id' => $challenge->id, 'user_id' => $existingUser?->id]
        );

        // Anti-enumeration: uniform 202 response regardless of account status
        $resendDelay = (int) config('messaging.otp.resend_delay_seconds', 120);
        $responseData = [
            'challenge_id' => $challenge->id,
            'session_id' => $challenge->id,
            'expires_in' => $ttl,
            'resend_after' => $resendDelay,
            'resend_available_in' => $resendDelay,
            'message' => 'Verification code sent successfully.',
        ];

        if (! app()->environment('production') || (bool) config('shop.demo_mode')) {
            $responseData['debug_code'] = $code;
        }

        return ApiResponse::success($responseData, [], 202);
    }
}
