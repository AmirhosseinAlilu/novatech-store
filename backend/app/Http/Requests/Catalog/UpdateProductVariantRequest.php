<?php

namespace App\Http\Requests\Catalog;

use App\Enums\AttributeType;
use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Rules\ValidAttributeValues;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update a variant.
 *
 * `product_id` has no rule: a variant is never moved between products. The
 * images pointing at it, the axes its values were checked against and the order
 * lines that will one day name its SKU all belong to the product it is already
 * on. A move would quietly invalidate all three.
 *
 * The compare-at price is only checked when the request supplies one. A request
 * that lowers `price_cents` alone can therefore leave a compare-at price below
 * it — which is why the store rule is joined by a re-check here rather than
 * trusted to stay true on its own.
 */
final class UpdateProductVariantRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        /** @var ProductVariant $variant */
        $variant = $this->route('variant');

        return [
            'sku' => [
                'sometimes', 'required', 'string', 'max:100',
                Rule::unique('product_variants', 'sku')->ignore($variant->id),
            ],
            'barcode' => [
                'sometimes', 'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'barcode')->ignore($variant->id),
            ],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'price_cents' => ['sometimes', 'required', 'integer', 'min:0', 'max:18446744073709551615'],
            'compare_price_cents' => [
                'sometimes', 'nullable', 'integer', 'min:0',
                // Falls back to the stored price when this request does not
                // change it, so the pair stays coherent either way.
                'gte:'.($this->filled('price_cents') ? 'price_cents' : 'current_price_cents'),
                'max:18446744073709551615',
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
            'price_cents.integer' => 'The variant price must be an integer in USD cents.',
            'price_cents.min' => 'The variant price must be at least 0 cents.',
            'compare_price_cents.integer' => 'The compare-at price must be an integer in USD cents.',
            'compare_price_cents.gte' => 'The compare-at price must be at least the variant price.',
        ];
    }

    /**
     * The variant's stored price, projected into the payload under a separate
     * name so `gte:` has something to compare against without pretending the
     * client sent it. It is merged in here, after the request has been bound
     * but before it is validated.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_default', 'is_active');

        /** @var ProductVariant|null $variant */
        $variant = $this->route('variant');

        if ($variant !== null) {
            $this->merge(['current_price_cents' => $variant->price_cents]);
        }
    }
}
