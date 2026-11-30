<?php

namespace App\Actions\Catalog;

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Support\Slug;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Define one allowed value of an attribute.
 *
 * Uniqueness here is scoped to the attribute, not global: "M" belongs under
 * both a Size attribute and a T-shirt fit attribute, and the second definition
 * must not be refused. The schema says so with a unique index on
 * (attribute_id, value) and (attribute_id, slug), and Slug::uniqueWithin()
 * honours the same scope when generating the slug.
 *
 * Adding a value changes nothing about existing products or variants. It only
 * widens what they are allowed to be assigned later.
 */
final class CreateAttributeValue
{
    /**
     * @param  array{value: string, slug?: string|null, sort_order?: int}  $data
     *
     * @throws ValidationException when the value or slug already exists under this attribute.
     */
    public function execute(Attribute $attribute, array $data): AttributeValue
    {
        try {
            return AttributeValue::create([
                'attribute_id' => $attribute->id,
                'value' => $data['value'],
                'slug' => ($data['slug'] ?? null) ?: Slug::uniqueWithin($attribute->values()->getQuery(), $data['value']),
                'sort_order' => $data['sort_order'] ?? 0,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                str_contains($e->getMessage(), 'slug') ? 'slug' : 'value' => str_contains($e->getMessage(), 'slug')
                    ? 'The slug has already been taken for this attribute.'
                    : 'This value already exists for this attribute.',
            ]);
        }
    }
}
