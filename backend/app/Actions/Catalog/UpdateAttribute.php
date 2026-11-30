<?php

namespace App\Actions\Catalog;

use App\Enums\AttributeType;
use App\Models\Attribute;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update an attribute definition.
 *
 * One field is guarded: `type`. A value's kind is inherited from its attribute,
 * so flipping a `variant` attribute to `descriptive` would turn every SKU
 * combination built on it into a product-level spec — the variants would keep
 * their pivot rows, but they would no longer be describing what makes them
 * different. That change is refused while any of the attribute's values are in
 * use; an unused attribute can be re-typed freely.
 *
 * `slug` is only written when the request carries one, as everywhere else in
 * the catalog: an omitted key means "leave it alone", not "regenerate it".
 */
final class UpdateAttribute
{
    /**
     * @param  array{
     *     name?: string,
     *     slug?: string|null,
     *     type?: string,
     *     unit?: string|null,
     *     is_filterable?: bool,
     *     sort_order?: int
     * }  $data
     *
     * @throws ValidationException when the slug is taken or the type change is unsafe.
     */
    public function execute(Attribute $attribute, array $data): Attribute
    {
        $type = $data['type'] ?? null;

        if ($type !== null && $type !== $attribute->type->value) {
            $this->guardTypeChange($attribute, AttributeType::from($type));
        }

        try {
            $attribute->fill(Arr::only($data, ['name', 'unit', 'is_filterable', 'sort_order']));

            if ($type !== null) {
                $attribute->type = $type;
            }

            $slug = $data['slug'] ?? null;

            if (is_string($slug) && $slug !== '') {
                $attribute->slug = $slug;
            }

            $attribute->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slug' => 'The slug has already been taken.',
            ]);
        }

        return $attribute;
    }

    /**
     * @throws ValidationException
     */
    private function guardTypeChange(Attribute $attribute, AttributeType $newType): void
    {
        // A product declaring this attribute as one of its axes is already
        // relying on the current kind, whatever its values are doing.
        if ($attribute->products()->exists()) {
            throw ValidationException::withMessages([
                'type' => 'This attribute is declared as an axis by at least one product. Remove it from those products before changing its type.',
            ]);
        }

        $valueIds = $attribute->values()->pluck('id');

        if ($valueIds->isEmpty()) {
            return;
        }

        // Re-typing a value that is currently attached to a variant or a product
        // would leave that link describing the wrong kind of thing.
        $inUse = $newType === AttributeType::Descriptive
            ? DB::table('variant_attribute_values')->whereIn('attribute_value_id', $valueIds)->exists()
            : DB::table('product_attribute_values')->whereIn('attribute_value_id', $valueIds)->exists();

        if (! $inUse) {
            return;
        }

        throw ValidationException::withMessages([
            'type' => $newType === AttributeType::Descriptive
                ? 'This attribute is used to define product variants. Remove it from those variants before making it descriptive.'
                : 'This attribute is used as a product specification. Remove it from those products before making it variant-defining.',
        ]);
    }
}
