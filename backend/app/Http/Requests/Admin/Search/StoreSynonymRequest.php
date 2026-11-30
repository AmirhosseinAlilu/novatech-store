<?php

namespace App\Http\Requests\Admin\Search;

use Illuminate\Foundation\Http\FormRequest;

final class StoreSynonymRequest extends FormRequest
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
            'terms' => ['required', 'array', 'min:2'],
            'terms.*' => ['required', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms.min' => 'Each synonym group must contain at least 2 terms.',
            'terms.*.required' => 'A synonym term cannot be empty.',
        ];
    }
}
