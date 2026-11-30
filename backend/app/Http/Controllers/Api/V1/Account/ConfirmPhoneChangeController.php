<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmPhoneChangeRequest;
use App\Http\Resources\UserResource;
use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Messaging\MessagingHasher;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use App\Support\ApiResponse;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

final class ConfirmPhoneChangeController extends Controller
{
    public function __invoke(
        ConfirmPhoneChangeRequest $request,
        MessagingHasher $hasher,
        SmsSender $smsSender
    ): JsonResponse {
        $user = $request->user();

        // 1. Step-up authentication if user already has a verified phone
        if ($user->hasVerifiedPhone()) {
            if ($request->filled('current_password')) {
                if (empty($user->password) || ! Hash::check((string) $request->input('current_password'), $user->password)) {
                    return ApiResponse::error('invalid_password', 'The current password is incorrect.', 422, 'current_password');
                }
            } elseif ($request->filled('current_phone_code')) {
                $oldChallengeQuery = OtpChallenge::where('user_id', $user->id)
                    ->where('purpose', 'phone_old');

                if ($request->filled('old_challenge_id')) {
                    $oldChallengeQuery->where('id', $request->input('old_challenge_id'));
                } else {
                    $oldChallengeQuery->whereNull('consumed_at')->latest();
                }

                $oldChallenge = $oldChallengeQuery->first();

                if (! $oldChallenge || $oldChallenge->isConsumed() || $oldChallenge->isExpired()) {
                    return ApiResponse::error('invalid_old_phone_code', 'The verification code for your current phone is invalid or has expired.', 422, 'current_phone_code');
                }

                $rawOldCode = TextNormalizer::digitsToLatin(trim((string) $request->input('current_phone_code')));

                $oldValid = $hasher->verifyOtp($oldChallenge->id, $oldChallenge->phone_hash, $rawOldCode, $oldChallenge->code_hash);
                if (! $oldValid) {
                    $oldChallenge->increment('attempts');
                    return ApiResponse::error('invalid_old_phone_code', 'The verification code for your current phone is incorrect.', 422, 'current_phone_code');
                }

                $oldChallenge->update(['consumed_at' => now()]);
            } else {
                return ApiResponse::error(
                    'step_up_required',
                    'To change your phone number, please verify your current password or the SMS code sent to your current number.',
                    422
                );
            }
        }

        // 2. Verify new phone challenge inside transaction
        $challengeId = (string) $request->input('challenge_id');
        $rawCode = TextNormalizer::digitsToLatin(trim((string) $request->input('code')));

        $result = DB::transaction(function () use ($challengeId, $rawCode, $user, $hasher, $smsSender, $request) {
            $challenge = OtpChallenge::where('id', $challengeId)
                ->where('purpose', 'phone_new')
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $challenge) {
                $hasher->verifyOtp('dummy', 'dummy', $rawCode, $hasher->dummyHash());
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422, 'code');
            }

            if ($challenge->isConsumed() || $challenge->isExpired()) {
                $hasher->verifyOtp($challenge->id, $challenge->phone_hash, $rawCode, $challenge->code_hash);
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422, 'code');
            }

            $isValid = $hasher->verifyOtp($challenge->id, $challenge->phone_hash, $rawCode, $challenge->code_hash);
            if (! $isValid) {
                $challenge->increment('attempts');
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422, 'code');
            }

            // Atomic consume
            $affected = OtpChallenge::where('id', $challenge->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            if ($affected !== 1) {
                return ApiResponse::error('invalid_code', 'The verification code is invalid or has expired.', 422, 'code');
            }

            // Retrieve new phone number
            $newPhoneStr = Cache::get("otp_phone:{$challenge->id}");
            if (! $newPhoneStr) {
                $phoneMeta = SmsMessage::where('recipient_hash', $challenge->phone_hash)->latest()->value('params_meta');
                $newPhoneStr = $phoneMeta['raw_receptor'] ?? null;
            }

            $newPhone = $newPhoneStr ? PhoneNumber::parse($newPhoneStr) : null;
            if (! $newPhone) {
                return ApiResponse::error('invalid_phone', 'The new phone number is invalid.', 422);
            }

            // Guard against duplicate claims
            $taken = User::whereIn('verified_phone', [$newPhone->e164(), $newPhone->national()])
                ->where('id', '!=', $user->id)
                ->exists();

            if ($taken) {
                return ApiResponse::error('phone_taken', 'This phone number is already registered to another account.', 422, 'phone');
            }

            $oldPhone = $user->verified_phone;
            $oldParsed = $oldPhone ? PhoneNumber::parse($oldPhone) : null;

            // Atomically update user's verified phone
            $user->forceFill([
                'verified_phone' => $newPhone->national(),
                'phone_verified_at' => now(),
            ])->save();

            // Clear rate limits
            RateLimiter::clear("otp_req_phone_hr:{$challenge->phone_hash}");

            // Send security notice to old phone if existed
            if ($oldParsed) {
                $smsSender->dispatch(
                    purpose: 'security',
                    recipient: $oldParsed,
                    template: 'security_phone_changed',
                    params: [],
                    options: ['user_id' => $user->id]
                );
            }

            // Audit log
            AuditLogger::record(
                action: 'user.phone_changed',
                entityType: 'users',
                entityId: $user->id,
                userId: $user->id,
                metadata: [
                    'old_phone_masked' => $oldParsed?->masked(),
                    'new_phone_masked' => $newPhone->masked(),
                ]
            );

            // Invalidate other active sessions
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }

            return ApiResponse::success(new UserResource($user));
        });

        return $result;
    }
}
