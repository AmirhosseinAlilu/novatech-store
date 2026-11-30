<?php

namespace App\Http\Requests\Checkout;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'address_id' => ['nullable', 'integer', 'min:1', Rule::exists('addresses', 'id')],
            'shipping_method_code' => ['nullable', 'string', Rule::exists('shipping_methods', 'code')],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ];
    }
}
