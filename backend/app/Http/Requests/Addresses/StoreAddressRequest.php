<?php

namespace App\Http\Requests\Addresses;

use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_phone' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! PhoneNumber::isValid((string) $value)) {
                        $fail('Please enter a valid US or international phone number.');
                    }
                },
            ],
            'province_id' => ['required', 'integer', 'min:1', Rule::exists('provinces', 'id')],
            'city_id' => ['required', 'integer', 'min:1', Rule::exists('cities', 'id')],
            'address_line' => ['required', 'string', 'min:10', 'max:500'],
            'postal_code' => ['required', 'string', 'regex:/^[A-Za-z0-9\s\-]{4,12}$/'],
            'plaque' => ['nullable', 'string', 'max:20'],
            'unit' => ['nullable', 'string', 'max:20'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'postal_code.regex' => 'Please enter a valid ZIP or postal code (4 to 12 characters).',
            'address_line.min' => 'Street address must be at least 10 characters.',
        ];
    }
}
