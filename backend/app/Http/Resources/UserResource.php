<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of a user.
 *
 * This is the only place that decides which user attributes leave the API, so
 * a new column stays private until it is added here on purpose. `password` and
 * `remember_token` are absent by construction, not by relying on
 * User::$hidden (docs/architecture/backend.md).
 *
 * `role` is exposed because the SPA needs it to decide which UI to show. It is
 * never accepted as input — see RegisterRequest and User::$fillable.
 *
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasPhone = isset($this->resource->verified_phone) && ! empty($this->resource->verified_phone);
        $parsedPhone = $hasPhone ? \App\Services\Messaging\PhoneNumber::parse($this->resource->verified_phone) : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'verified_phone_masked' => $parsedPhone?->masked(),
            'has_verified_phone' => $this->resource instanceof User ? $this->resource->hasVerifiedPhone() : false,
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
