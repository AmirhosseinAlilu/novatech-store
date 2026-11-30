<?php

namespace App\Http\Requests\StockAlerts;

use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

final class StoreStockAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->user('sanctum') ?? $this->user();
        $phoneRequired = ! $user || empty($user->verified_phone);

        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'phone' => [
                $phoneRequired ? 'required' : 'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value && PhoneNumber::parse((string) $value) === null) {
                        $fail('Please enter a valid US or international phone number.');
                    }
                },
            ],
        ];
    }
}
