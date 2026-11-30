<?php

namespace App\Http\Requests\Admin\Refunds;

use Illuminate\Foundation\Http\FormRequest;

final class StoreGoodwillRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('returns.refund') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:100'],
            'reason' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'is_manual' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'The refund amount is required.',
            'amount.min' => 'The refund amount must be at least 100 cents ($1.00).',
            'reason.required' => 'A reason for the goodwill refund is required.',
        ];
    }
}
