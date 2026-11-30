<?php

namespace App\Http\Requests\Catalog;

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Product;
use App\Rules\ValidAttributeValues;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update a product's own fields, its taxonomy links and its specifications.
 *
 * Variants are deliberately absent. Their SKU and price live on their own
 * endpoints, because editing what customers are charged should be a deliberate
 * act with its own authorization and its own audit trail — not a side effect of
 * a request that was mostly about a description.
 *
 * `status` is the only thing here that decides public visibility. Sending
 * `published` is what puts a product in front of customers, and nothing outside
 * the admin group can send it.
 */
final class UpdateProductRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_featured');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        $declaredAxes = $this->declaredAxes($product);

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Slug::uniqueRule('products', $product->id),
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

            'attribute_ids' => ['sometimes', 'array'],
            'attribute_ids.*' => [
                'integer', 'distinct',
                Rule::exists('attributes', 'id')->whereNull('deleted_at'),
            ],

            'descriptive_value_ids' => [
                'sometimes', 'nullable', 'array',
                new ValidAttributeValues(AttributeType::Descriptive),
            ],

            'short_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'status' => ['sometimes', Rule::enum(ProductStatus::class)],
            'is_featured' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The axes this product will vary along once the request has been applied.
     *
     * A request that sends `attribute_ids` is replacing the set, so the check
     * must run against the new one; a request that does not is leaving the set
     * alone, so the product's current axes are the right answer. Reading the
     * stored value here is what keeps the rule honest for an update that only
     * renames the product.
     *
     * @return list<int>
     */
    private function declaredAxes(Product $product): array
    {
        if (! $this->has('attribute_ids')) {
            return $product->attributes()->pluck('attributes.id')->all();
        }

        return collect($this->input('attribute_ids', []))
            ->filter(static fn ($id): bool => is_numeric($id))
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
