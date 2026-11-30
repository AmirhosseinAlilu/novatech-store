<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Category;
use App\Rules\ValidCategoryParent;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update a category, partially.
 *
 * Every field is `sometimes`, so a request that sends only `is_active` changes
 * only that. The distinction the catalog relies on is between a key that is
 * absent — leave the value alone — and a key sent as null, which for
 * `parent_id` means "move this category to the root" and for `description`
 * means "clear it". Both are honoured; neither can be expressed by the other.
 *
 * The category being edited is passed to ValidCategoryParent so it can reject a
 * parent that is itself or one of its own descendants; the rule walks the
 * ancestor chain rather than trusting the payload.
 */
final class UpdateCategoryRequest extends FormRequest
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
        /** @var Category $category */
        $category = $this->route('category');

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('categories', $category->id),
            ],
            'parent_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
                new ValidCategoryParent($category),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'image_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
