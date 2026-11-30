<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\UnlinkUserPhoneRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Messaging\PhoneNumber;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class UnlinkUserPhoneController extends Controller
{
    public function __invoke(int $id, UnlinkUserPhoneRequest $request): JsonResponse
    {
        $targetUser = User::findOrFail($id);

        if (! $targetUser->hasVerifiedPhone()) {
            return ApiResponse::error('phone_missing', 'This user does not have a verified phone number.', 422);
        }

        $oldPhone = $targetUser->verified_phone;
        $oldParsed = $oldPhone ? PhoneNumber::parse($oldPhone) : null;
        $reason = (string) $request->input('reason');

        $targetUser->forceFill([
            'verified_phone' => null,
            'phone_verified_at' => null,
        ])->save();

        AuditLogger::record(
            action: 'admin.user.phone_unlinked',
            entityType: 'users',
            entityId: $targetUser->id,
            userId: $request->user()->id,
            metadata: [
                'old_phone_masked' => $oldParsed?->masked(),
                'reason' => $reason,
            ]
        );

        return ApiResponse::success(new UserResource($targetUser));
    }
}
