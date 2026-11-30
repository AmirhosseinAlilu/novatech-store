<?php

namespace App\Http\Requests\Returns;

use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreReturnRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_number' => ['required', 'string', 'exists:orders,number'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.reason' => ['required', 'string', Rule::enum(ReturnReason::class)],
            'items.*.condition' => ['required', 'string', Rule::enum(ReturnCondition::class)],
            'items.*.customer_comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_number.required' => 'Order number is required.',
            'order_number.exists' => 'The specified order was not found.',
            'items.required' => 'At least one item must be selected for return.',
            'items.min' => 'At least one item must be selected for return.',
            'items.*.order_item_id.required' => 'Order item ID is required.',
            'items.*.order_item_id.exists' => 'The specified order item was not found.',
            'items.*.quantity.required' => 'Return quantity is required.',
            'items.*.quantity.min' => 'Return quantity must be at least 1.',
            'items.*.reason.required' => 'Return reason is required.',
            'items.*.condition.required' => 'Item and packaging condition is required.',
        ];
    }
}
