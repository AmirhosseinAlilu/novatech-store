<?php

namespace App\Actions\Catalog;

use App\Models\AttributeValue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Rename or reorder an attribute value.
 *
 * A value is never moved to a different attribute. The variants and products
 * already carrying it were validated against the old attribute's kind and its
 * declaration as an axis, so a move would leave those links pointing at
 * something the product never agreed to vary along.
 *
 * Renaming is safe: pivot rows reference the id, and the slug is left exactly
 * as it was unless the request supplies a new one. As everywhere else in the
 * catalog, an omitted key means "leave it alone" — silently regenerating a slug
 * from a renamed value would move a URL customers may already have.
 */
final class UpdateAttributeValue
{
    /**
     * @param  array{value?: string, slug?: string|null, sort_order?: int}  $data
     *
     * @throws ValidationException when the value or slug already exists under this attribute.
     */
    public function execute(AttributeValue $value, array $data): AttributeValue
    {
        try {
            $value->fill(Arr::only($data, ['value', 'sort_order']));

            $slug = $data['slug'] ?? null;

            if (is_string($slug) && $slug !== '') {
                $value->slug = $slug;
            }

            $value->save();
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                str_contains($e->getMessage(), 'slug') ? 'slug' : 'value' => str_contains($e->getMessage(), 'slug')
                    ? 'The slug has already been taken for this attribute.'
                    : 'This value already exists for this attribute.',
            ]);
        }

        return $value;
    }
}
