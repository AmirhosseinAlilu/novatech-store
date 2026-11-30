<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\AuditLogger;
use App\Services\Messaging\PhoneNumber;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class UnlinkPhoneController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasVerifiedPhone()) {
            return ApiResponse::error('phone_missing', 'Your account does not have a verified phone number.', 422);
        }

        // Only allowed if user has both email and password set
        if (empty($user->email) || empty($user->password)) {
            return ApiResponse::error(
                'phone_required',
                'To unlink your phone number, please set an email address and password first.',
                422
            );
        }

        $oldPhone = $user->verified_phone;
        $oldParsed = $oldPhone ? PhoneNumber::parse($oldPhone) : null;

        $user->forceFill([
            'verified_phone' => null,
            'phone_verified_at' => null,
        ])->save();

        // Audit log
        AuditLogger::record(
            action: 'user.phone_unlinked',
            entityType: 'users',
            entityId: $user->id,
            userId: $user->id,
            metadata: [
                'old_phone_masked' => $oldParsed?->masked(),
            ]
        );

        Log::channel('security')->info('User unlinked verified phone', [
            'user_id' => $user->id,
            'email' => $user->email,
            'old_phone_masked' => $oldParsed?->masked(),
        ]);

        return ApiResponse::success(new UserResource($user));
    }
}
