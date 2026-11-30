<?php

namespace App\Http\Requests\Account;

use App\Services\Messaging\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class RequestPhoneOtpRequest extends FormRequest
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
            'purpose' => ['sometimes', 'string', 'in:phone_new,phone_old'],
            'phone' => [
                'required_if:purpose,phone_new',
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value && ! PhoneNumber::isValid((string) $value)) {
                        $fail('Please enter a valid US or international phone number.');
                    }
                },
            ],
        ];
    }
}
