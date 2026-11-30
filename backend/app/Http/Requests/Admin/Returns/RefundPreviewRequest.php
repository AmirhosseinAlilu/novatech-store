<?php

namespace App\Http\Requests\Admin\Returns;

use Illuminate\Foundation\Http\FormRequest;

final class RefundPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('returns.process') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.return_item_id' => ['required', 'integer', 'exists:return_items,id'],
            'items.*.quantity_accepted' => ['required', 'integer', 'min:0'],
            'items.*.deduction_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.deduction_reason_code' => ['nullable', 'string', 'max:64'],
            'refund_shipping' => ['nullable', 'boolean'],
            'shipping_override_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
