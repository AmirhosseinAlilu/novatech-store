<?php

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The cart's "add a variant" payload.
 *
 * The client sends only what it is allowed to choose — a variant and a
 * quantity. Price, total, discount and any other money field are ignored;
 * the backend decides all of them. The variant is resolved server-side so a
 * request cannot name a variant that does not exist.
 */
final class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'min:1', Rule::exists('product_variants', 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('shop.cart.max_quantity_per_line')],
        ];
    }

    public function messages(): array
    {
        return [
            'variant_id.exists' => 'This product variant is unavailable.',
            'quantity.min' => 'Quantity must be at least 1.',
            'quantity.max' => 'Quantity exceeds the allowed limit.',
        ];
    }
}
