<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateCredentialsRequest extends FormRequest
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
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'string', 'email'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'current_password' => ['sometimes', 'nullable', 'string'],
            'challenge_id' => ['sometimes', 'nullable', 'string', 'uuid'],
            'code' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
