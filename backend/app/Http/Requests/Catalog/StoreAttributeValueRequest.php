<?php

namespace App\Http\Requests\Catalog;

use App\Models\Attribute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Define one allowed value of an attribute.
 *
 * Uniqueness is scoped to the attribute, matching the index on
 * (attribute_id, value): "M" is a legitimate value under both a Size attribute
 * and a T-shirt fit attribute, and this rule must not refuse the second one.
 * AttributeValue carries no soft delete, so there is no trashed scope to
 * account for here either.
 */
final class StoreAttributeValueRequest extends FormRequest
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
        /** @var Attribute $attribute */
        $attribute = $this->route('attribute');

        return [
            'value' => [
                'required', 'string', 'max:255',
                Rule::unique('attribute_values', 'value')->where('attribute_id', $attribute->id),
            ],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Rule::unique('attribute_values', 'slug')->where('attribute_id', $attribute->id),
            ],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'value.unique' => 'This value already exists for this attribute.',
            'slug.unique' => 'The slug has already been taken for this attribute.',
        ];
    }
}
