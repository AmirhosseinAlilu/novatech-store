<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Login credentials.
 *
 * No `Password::defaults()` here on purpose: a password policy must never gate
 * a login attempt. Only format is checked.
 *
 * There is also no `exists:users,email` rule — that would turn this endpoint
 * into an account-existence oracle. LoginUser answers the same generic message
 * whether the address is unknown or the password is wrong.
 */
final class LoginRequest extends FormRequest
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
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            // Optional "stay signed in" flag; it maps to Sanctum's remember cookie.
            'remember' => ['sometimes', 'boolean'],
        ];
    }
}
