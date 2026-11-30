<?php

namespace App\Http\Requests\Auth;

use App\Services\Messaging\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class OtpRequestCodeRequest extends FormRequest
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
            'phone' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! PhoneNumber::isValid((string) $value)) {
                        $fail('Please enter a valid US or international phone number.');
                    }
                },
            ],
        ];
    }
}
