<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Complete a password reset with a token from the emailed link.
 *
 * The token's validity is not a validation rule: Laravel's password broker owns
 * token storage, expiry and one-time use, so checking it here would duplicate
 * (and eventually contradict) that logic. ResetUserPassword asks the broker.
 */
final class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
