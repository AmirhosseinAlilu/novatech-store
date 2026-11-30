<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Brand;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Update a brand, partially.
 *
 * `is_active` is how a brand is retired: setting it false hides the brand and
 * its products from the public catalogue without touching a single product row.
 * That is the safe removal the Phase 4 brief asks for, and it is why
 * DeleteBrand is a soft delete rather than a cascade.
 */
final class UpdateBrandRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_active');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Brand $brand */
        $brand = $this->route('brand');

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('brands', $brand->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'website_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
