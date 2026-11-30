<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmPhoneChangeRequest extends FormRequest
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
            'challenge_id' => ['required', 'string', 'uuid'],
            'code' => ['required', 'string'],
            'current_password' => ['sometimes', 'nullable', 'string'],
            'current_phone_code' => ['sometimes', 'nullable', 'string'],
            'old_challenge_id' => ['sometimes', 'nullable', 'string', 'uuid'],
        ];
    }
}
