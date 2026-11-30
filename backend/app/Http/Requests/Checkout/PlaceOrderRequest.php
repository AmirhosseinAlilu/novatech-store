<?php

namespace App\Http\Requests\Checkout;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'min:1'],
            'shipping_method_code' => ['required', 'string', Rule::exists('shipping_methods', 'code')],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'gateway' => ['nullable', 'string', 'max:50'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:' . config('shop.checkout.note_max_length')],
            'marketing_consent' => ['sometimes', 'boolean'],
        ];
    }
}
