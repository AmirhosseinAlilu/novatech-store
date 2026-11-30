<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Change the password of the signed-in user.
 *
 * `current_password:web` makes the user prove they still know the old password,
 * so a stolen session alone cannot lock the real owner out. It checks against
 * the `web` guard, which is the guard Sanctum resolves sessions through.
 *
 * `different` then rejects a "change" that changes nothing.
 */
final class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already requires auth:sanctum. This is a belt-and-braces
        // guard so the endpoint cannot silently become reachable if the route
        // middleware is ever edited away.
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::defaults(), 'different:current_password'],
        ];
    }
}
