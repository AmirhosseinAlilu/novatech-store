<?php

namespace App\Http\Requests\Admin\Refunds;

use Illuminate\Foundation\Http\FormRequest;

final class CompleteManualRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('returns.refund') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'external_reference' => [
                'required',
                'string',
                'min:4',
                'max:64',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $cleaned = preg_replace('/[\s\-]/', '', (string) $value);

                    // Check for 16-digit debit/credit card number pattern
                    if (preg_match('/^\d{16}$/', $cleaned)) {
                        $fail('Entering a card number or IBAN as a reference ID is not allowed. Please enter only the bank transfer reference or receipt ID.');
                        return;
                    }

                    // Check for IBAN pattern (e.g. IR + 24 digits)
                    if (preg_match('/^IR\d{24}$/i', $cleaned)) {
                        $fail('Entering a card number or IBAN as a reference ID is not allowed. Please enter only the bank transfer reference or receipt ID.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'external_reference.required' => 'A bank transfer reference ID is required.',
            'external_reference.min' => 'The bank transfer reference ID must be at least 4 characters.',
            'external_reference.max' => 'The bank transfer reference ID may not be greater than 64 characters.',
        ];
    }
}
