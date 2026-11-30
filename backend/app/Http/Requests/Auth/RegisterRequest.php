<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Public customer sign-up.
 *
 * There is deliberately NO `role` rule: a role is never accepted from a public
 * payload. RegisterUser assigns UserRole::Customer server-side and `role` is
 * absent from User::$fillable, so a request that smuggles `role=admin` is
 * ignored rather than rejected. RegistrationTest covers that.
 */
final class RegisterRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            // Password::defaults() is the framework policy (min 8 today). It is
            // read from one place so every password endpoint tightens together.
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'marketing_consent' => ['sometimes', 'boolean'],
        ];
    }
}
