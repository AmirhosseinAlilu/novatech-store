<?php

namespace App\Http\Requests\Returns;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateReturnShipmentRequest extends FormRequest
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
            'carrier' => ['required', 'string', 'max:100'],
            'tracking_code' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'carrier.required' => 'Shipping carrier or method name is required.',
            'tracking_code.required' => 'Tracking code is required.',
        ];
    }
}
