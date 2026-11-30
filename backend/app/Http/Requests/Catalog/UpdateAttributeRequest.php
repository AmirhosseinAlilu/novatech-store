<?php

namespace App\Http\Requests\Catalog;

use App\Enums\AttributeType;
use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Attribute;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update an attribute definition, partially.
 *
 * Changing `type` is allowed by the rules and refused by the Action when it
 * would break something — the check needs to know which of this attribute's
 * values are in use, which is not a question a validation rule can answer on
 * its own. The 422 it raises lands in the same envelope as a rule failure.
 */
final class UpdateAttributeRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_filterable');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Attribute $attribute */
        $attribute = $this->route('attribute');

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('attributes', $attribute->id),
            ],
            'type' => ['sometimes', 'required', Rule::enum(AttributeType::class)],
            'unit' => ['sometimes', 'nullable', 'string', 'max:32'],
            'is_filterable' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
