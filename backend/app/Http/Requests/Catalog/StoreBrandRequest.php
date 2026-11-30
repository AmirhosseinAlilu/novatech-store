<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create a brand.
 *
 * There is no `logo_path` rule on purpose. Brand logos have no upload endpoint
 * in Phase 4, and the only way to fill that column would be to accept a path
 * from the client — a location chosen by the caller, which is the one thing
 * docs/architecture/security.md says never to trust. The column waits for the
 * phase that adds a real upload.
 */
final class StoreBrandRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('brands'),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // Stored as given and rendered by the SPA; never fetched server-side.
            // The `url` rule keeps a relative or javascript: value out.
            'website_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
