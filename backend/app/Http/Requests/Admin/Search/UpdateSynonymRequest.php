<?php

namespace App\Http\Requests\Admin\Search;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateSynonymRequest extends FormRequest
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
            'terms' => ['sometimes', 'array', 'min:2'],
            'terms.*' => ['required', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
