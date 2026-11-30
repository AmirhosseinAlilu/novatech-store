<?php

namespace App\Http\Requests\Catalog;

use App\Models\Attribute;
use App\Models\AttributeValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update an attribute value.
 *
 * `attribute_id` is not accepted, and the nested route is scoped so a value can
 * only be reached through the attribute it belongs to. Moving a value between
 * attributes would invalidate every variant and product already carrying it:
 * their links were checked against the old attribute's kind and its declaration
 * as an axis.
 */
final class UpdateAttributeValueRequest extends FormRequest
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

        /** @var AttributeValue $value */
        $value = $this->route('value');

        return [
            'value' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('attribute_values', 'value')
                    ->where('attribute_id', $attribute->id)
                    ->ignore($value->id),
            ],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Rule::unique('attribute_values', 'slug')
                    ->where('attribute_id', $attribute->id)
                    ->ignore($value->id),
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
