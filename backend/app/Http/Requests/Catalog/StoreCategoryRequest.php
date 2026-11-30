<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Rules\ValidCategoryParent;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a category.
 *
 * `authorize()` returns true because authorization is not this class's job: the
 * route sits inside the admin group and is already behind `auth:sanctum` and
 * `role:admin`. Repeating the check here would be a second, weaker copy of a
 * decision the router has made.
 *
 * Slug uniqueness is delegated to `Slug::uniqueRule()`, which deliberately does
 * *not* exclude soft-deleted rows — see that method for why freeing a deleted
 * category's slug in validation would only move the failure to the insert.
 */
final class StoreCategoryRequest extends FormRequest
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
                Slug::uniqueRule('categories'),
            ],
            'parent_id' => [
                'sometimes', 'nullable', 'integer',
                // A raw `exists` does not apply the soft-delete scope, so a
                // deleted category would otherwise be an acceptable parent.
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
                new ValidCategoryParent,
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'image_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
