<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The public brand listing's query string.
 *
 * Brands are paginated where categories are not: a brand list is a flat,
 * potentially long set of rows that a storefront pages through, while a
 * category list is a small tree whose hierarchy would be broken by splitting it
 * across pages. The difference is deliberate and is documented in
 * docs/api/overview.md.
 */
final class ListBrandsRequest extends FormRequest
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
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes', 'integer', 'min:1',
                'max:'.config('catalog.pagination.max_per_page'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'per_page.max' => 'The page size may not be greater than '.config('catalog.pagination.max_per_page').'.',
        ];
    }
}
