<?php

namespace App\Http\Requests\Admin\Returns;

use App\Enums\InspectionResult;
use App\Enums\RestockDisposition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InspectReturnRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1'],
            'items.*.return_item_id' => ['required', 'integer', 'exists:return_items,id'],
            'items.*.quantity_received' => ['required', 'integer', 'min:0'],
            'items.*.quantity_accepted' => ['required', 'integer', 'min:0'],
            'items.*.inspection_result' => ['required', 'string', Rule::enum(InspectionResult::class)],
            'items.*.restock_disposition' => ['required', 'string', Rule::enum(RestockDisposition::class)],
            'items.*.deduction_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.deduction_reason_code' => ['nullable', 'string', 'max:64'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
            'refund_shipping' => ['nullable', 'boolean'],
            'shipping_override_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
