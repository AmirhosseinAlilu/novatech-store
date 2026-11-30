<?php

namespace App\Http\Requests\Catalog;

use App\Enums\AttributeType;
use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Product;
use App\Rules\ValidAttributeValues;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a variant to an existing product.
 *
 * The declared axes are read from the product rather than from the payload: a
 * variant added after the fact must fit the product as it already is, so its
 * attribute values can only be values of an attribute the product already
 * varies along. Widening the axes is a product edit, not a variant edit.
 */
final class StoreProductVariantRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_default', 'is_active');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'sku' => [
                'required', 'string', 'max:100',
                // Table-based, so trashed variants are included — matching what
                // the unique index actually enforces.
                Rule::unique('product_variants', 'sku'),
            ],
            'barcode' => [
                'sometimes', 'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'barcode'),
            ],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'price_cents' => ['required', 'integer', 'min:0', 'max:18446744073709551615'],
            'compare_price_cents' => [
                'sometimes', 'nullable', 'integer', 'min:0',
                'gte:price_cents', 'max:18446744073709551615',
            ],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'attribute_value_ids' => [
                'sometimes', 'nullable', 'array',
                new ValidAttributeValues(
                    AttributeType::Variant,
                    $product->attributes()->pluck('attributes.id')->all(),
                    mustBeDeclaredAxis: true,
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'price_cents.required' => 'The variant price in USD cents is required.',
            'price_cents.integer' => 'The variant price must be an integer in USD cents.',
            'price_cents.min' => 'The variant price must be at least 0 cents.',
            'compare_price_cents.integer' => 'The compare-at price must be an integer in USD cents.',
            'compare_price_cents.gte' => 'The compare-at price must be at least the variant price.',
        ];
    }
}
