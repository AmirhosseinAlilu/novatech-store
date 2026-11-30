<?php

namespace App\Http\Requests\Admin\Returns;

use Illuminate\Foundation\Http\FormRequest;

final class RejectReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('returns.process') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rejection_reason_code' => ['required', 'string', 'max:64'],
            'note' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rejection_reason_code.required' => 'A rejection reason code is required.',
            'note.required' => 'An explanation note for the customer is required.',
        ];
    }
}
