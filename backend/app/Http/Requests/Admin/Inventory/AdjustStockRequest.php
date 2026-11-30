<?php

namespace App\Http\Requests\Admin\Inventory;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Correct a variant's physical stock count.
 *
 * `quantity` is signed and deliberately not clamped at zero: a positive number
 * restocks a shelf, a negative one writes a damaged or counted-short unit off.
 * The absolute size is bounded so a typo cannot silently zero a warehouse.
 *
 * `reason` is the ledger entry's free-text note — what a manager writes to say
 * "restocked from supplier" or "damaged in transit". Optional because an
 * adjustment is still valid without it; the before/after numbers are the audit.
 */
final class AdjustStockRequest extends FormRequest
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
            'quantity' => ['required', 'integer', 'not_in:0', 'min:-9999', 'max:9999'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
