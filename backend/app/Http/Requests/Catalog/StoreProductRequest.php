<?php

namespace App\Http\Requests\Catalog;

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Rules\ValidAttributeValues;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a product, its taxonomy links and its variants in one request.
 *
 * Variants are required and at least one must be present. A product with no
 * variant is a product nobody can buy — under ADR-004 the variant is the
 * sellable unit — and the alternative (quietly inventing a default variant)
 * would mean inventing a price, which this project never does on the client's
 * behalf. One round trip that creates something coherent beats two that can
 * leave a half-product behind.
 *
 * The SKU and barcode rules are table-based rather than model-based, which
 * matters here: `product_variants` is soft-deleted, and its unique index still
 * holds a trashed row's SKU. A model-backed rule would exclude those rows and
 * pass a payload the insert then rejects; a table-backed rule queries the table
 * as MySQL sees it, so the two agree.
 */
final class StoreProductRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_featured', 'variants.*.is_default', 'variants.*.is_active');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $declaredAxes = $this->declaredAxes();

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('products'),
            ],
            'brand_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('brands', 'id')->whereNull('deleted_at'),
            ],

            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => [
                'integer', 'distinct',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],

            // The axes this product varies along. Every variant value below must
            // belong to one of these, which is checked against $declaredAxes.
            'attribute_ids' => ['sometimes', 'array'],
            'attribute_ids.*' => [
                'integer', 'distinct',
                Rule::exists('attributes', 'id')->whereNull('deleted_at'),
            ],

            // Product-level specs: descriptive values only, never a variant value.
            'descriptive_value_ids' => [
                'sometimes', 'nullable', 'array',
                new ValidAttributeValues(AttributeType::Descriptive),
            ],

            'short_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'status' => ['sometimes', Rule::enum(ProductStatus::class)],
            'is_featured' => ['sometimes', 'boolean'],

            'variants' => ['required', 'array', 'min:1', 'max:200'],
            'variants.*.sku' => [
                'required', 'string', 'max:100',
                Rule::unique('product_variants', 'sku'),
            ],
            'variants.*.barcode' => [
                'sometimes', 'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'barcode'),
            ],
            'variants.*.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Integer USD cents, never a float and never a decimal. The upper bound
            // is the column's own (BIGINT UNSIGNED), so nothing that validates
            // here can overflow on insert.
            'variants.*.price_cents' => ['required', 'integer', 'min:0', 'max:18446744073709551615'],
            // The "was" price is only meaningful above the current one; the
            // wildcard resolves to the same variant's price.
            'variants.*.compare_price_cents' => [
                'sometimes', 'nullable', 'integer', 'min:0',
                'gte:variants.*.price_cents',
                'max:18446744073709551615',
            ],
            'variants.*.is_default' => ['sometimes', 'boolean'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'variants.*.attribute_value_ids' => [
                'sometimes', 'nullable', 'array',
                new ValidAttributeValues(AttributeType::Variant, $declaredAxes, mustBeDeclaredAxis: true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'variants.required' => 'A product needs at least one variant; the variant is the sellable unit.',
            'variants.min' => 'A product needs at least one variant; the variant is the sellable unit.',
            'variants.*.price_cents.required' => 'Each variant must have a price in cents.',
            'variants.*.price_cents.integer' => 'The variant price must be an integer in USD cents.',
            'variants.*.price_cents.min' => 'The variant price must be at least 0 cents.',
            'variants.*.compare_price_cents.integer' => 'The compare-at price must be an integer in USD cents.',
            'variants.*.compare_price_cents.gte' => 'The compare-at price must be at least the variant price.',
        ];
    }

    /**
     * The attribute ids this payload declares as axes, as integers.
     *
     * Read from the raw input rather than from `validated()`, because the rules
     * are built before validation has run and the variant rule needs the list
     * in order to exist at all.
     *
     * @return list<int>
     */
    private function declaredAxes(): array
    {
        return collect($this->input('attribute_ids', []))
            ->filter(static fn ($id): bool => is_numeric($id))
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
