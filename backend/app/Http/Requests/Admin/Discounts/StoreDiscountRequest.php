<?php

namespace App\Http\Requests\Admin\Discounts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a discount campaign.
 *
 * `type` is the percentage-vs-fixed contract that mirrors the coupon model.
 * `value` is percent or integer USD cents — the service reads it the same way. An empty
 * `applicable_items` means storewide; each item resolves to a product or
 * category through the `applicable_type` string.
 */
final class StoreDiscountRequest extends FormRequest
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
            'code' => ['sometimes', 'nullable', 'string', 'max:64', 'unique:discounts,code'],
            'type' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', Rule::in(['percentage', 'fixed'])],
            'value' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'integer', 'min:1'],
            'min_order_amount' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'max_discount_amount' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'usage_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'applicable_items' => ['sometimes', 'array'],
            'applicable_items.*.type' => ['required_with:applicable_items', 'string', Rule::in(['product', 'category'])],
            'applicable_items.*.id' => ['required_with:applicable_items', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'The discount type must be either percentage or fixed.',
            'value.integer' => 'The discount value must be an integer (percent or USD cents).',
            'value.min' => 'The discount value must be at least 1.',
            'min_order_amount.integer' => 'The minimum order amount must be an integer in USD cents.',
            'max_discount_amount.integer' => 'The maximum discount amount must be an integer in USD cents.',
            'expires_at.after' => 'The expiration date must be after the start date.',
        ];
    }
}
