<?php

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The cart's "change the quantity" payload.
 *
 * Quantity is absolute — the client says what the new count is, not how
 * much to add. `0` is not allowed here because zero means "delete the line",
 * which is the DELETE endpoint's job, not a PATCH's silent side effect.
 */
final class UpdateCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('shop.cart.max_quantity_per_line')],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.min' => 'Quantity must be at least 1.',
            'quantity.max' => 'Quantity exceeds the allowed limit.',
        ];
    }
}
