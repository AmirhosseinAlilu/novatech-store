<?php

namespace App\Http\Requests\Catalog;

use App\Enums\AttributeType;
use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Define a reusable attribute.
 *
 * `type` defaults to `variant` when omitted, which is the common case: an
 * attribute is usually introduced because a product is about to vary along it.
 * A descriptive attribute is one that only ever describes, and has to be asked
 * for explicitly.
 */
final class StoreAttributeRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('attributes'),
            ],
            'type' => ['sometimes', Rule::enum(AttributeType::class)],
            // A display hint only ("GB", "cm"); the value itself is a string in
            // `value`, so nothing here is parsed or converted.
            'unit' => ['sometimes', 'nullable', 'string', 'max:32'],
            'is_filterable' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
