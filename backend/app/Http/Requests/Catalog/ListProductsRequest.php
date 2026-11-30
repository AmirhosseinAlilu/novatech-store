<?php

namespace App\Http\Requests\Catalog;

use App\Enums\ProductSort;
use App\Http\Requests\Concerns\NormalisesBooleans;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The public product listing's query string.
 *
 * Validating a read is not ceremony. Every value here ends up inside a query
 * or a cache key, and the two that matter most are handled explicitly:
 *
 *   - `sort` is checked against the ProductSort enum, so the only strings that
 *     reach `orderBy()` are the enum's own cases. `?sort=id;drop` is a 422,
 *     not a syntax error.
 *   - `per_page` is capped. The Action clamps it too; the rule exists so a
 *     client asking for a million rows gets a 422 explaining the ceiling
 *     instead of silently being given a different page size.
 *
 * `attr[slug]` is the dynamic half: the keys are attribute slugs the
 * dictionary marked filterable, the values are comma-separated value slugs.
 * Unknown attribute slugs and unknown value slugs are not rejected — they are
 * ignored by the query builder, which is what the brief's "unknown params
 * ignored" calls for. A filter that silently yields no products is safer than
 * a filter that silently yields all of them.
 *
 * `price_min`/`price_max` are integer USD cents — never floats, never dollars. The
 * unit is always cents so a client cannot guess the scale and get it wrong.
 */
final class ListProductsRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('in_stock');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => [
                'sometimes', 'nullable', 'string',
                'min:'.config('catalog.search.min_length'),
                'max:'.config('catalog.search.max_length'),
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes', 'integer', 'min:1',
                'max:'.config('catalog.pagination.max_per_page'),
            ],
            'sort' => ['sometimes', 'string', Rule::in(ProductSort::values())],

            'category' => ['sometimes', 'string', 'max:255'],
            'brand' => ['sometimes', 'string', 'max:255', 'regex:/^[a-z0-9\-]+(,[a-z0-9\-]+){0,9}$/i'],

            'price_min' => ['sometimes', 'integer', 'min:0'],
            'price_max' => [
                'sometimes', 'integer', 'min:0',
                $this->maxNotBelowMin(),
            ],
            'min_discount' => ['sometimes', 'integer', 'min:1', 'max:99'],
            'in_stock' => ['sometimes', 'boolean'],
            'min_rating' => ['sometimes', 'integer', 'min:1', 'max:5'],

            'attr' => ['sometimes', 'array', 'max:'.config('catalog.filters.max_attributes')],
            'attr.*' => [
                'sometimes', 'string', 'max:'.config('catalog.filters.max_values_per_attribute') * 64,
            ],
        ];
    }

    /**
     * Reject a range whose ceiling is under its floor.
     *
     * Spelled out as a closure rather than `gte:price_min`, because the
     * built-in comparison rule fails when the field it names is absent — and
     * `?price_max=…` on its own is the single most common way to ask for a
     * price ceiling. A missing bound is not compared against at all.
     */
    private function maxNotBelowMin(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $min = $this->input('price_min');

            if ($min !== null && (int) $value < (int) $min) {
                $fail('The maximum price must be greater than or equal to the minimum price.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sort.in' => 'The sort must be one of: '.implode(', ', ProductSort::values()).'.',
            'brand.regex' => 'Brands must be comma-separated slugs, at most ten.',
            'per_page.max' => 'The page size may not be greater than '.config('catalog.pagination.max_per_page').'.',
            'q.min' => 'The search term must be at least '.config('catalog.search.min_length').' characters.',
        ];
    }
}
