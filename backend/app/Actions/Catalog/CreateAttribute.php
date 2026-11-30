<?php

namespace App\Actions\Catalog;

use App\Enums\AttributeType;
use App\Models\Attribute;
use App\Support\Slug;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Define a reusable attribute.
 *
 * The type is decided here and is a real fork in the model, not a label: a
 * `variant` attribute splits a product into SKUs, a `descriptive` one only
 * describes it. Neither choice creates anything else — values are added
 * separately, and no product is touched.
 *
 * The slug is generated from the name when the request omits one. Non-Latin names
 * transliterate to nothing under Str::slug(), so Slug::unique() falls back to a
 * random token rather than producing an empty unique key.
 */
final class CreateAttribute
{
    /**
     * @param  array{
     *     name: string,
     *     slug?: string|null,
     *     type?: string,
     *     unit?: string|null,
     *     is_filterable?: bool,
     *     sort_order?: int
     * }  $data
     *
     * @throws ValidationException when the slug is already taken.
     */
    public function execute(array $data): Attribute
    {
        try {
            return Attribute::create([
                'name' => $data['name'],
                'slug' => ($data['slug'] ?? null) ?: Slug::unique(Attribute::class, $data['name']),
                'type' => $data['type'] ?? AttributeType::Variant->value,
                'unit' => $data['unit'] ?? null,
                'is_filterable' => $data['is_filterable'] ?? false,
                'sort_order' => $data['sort_order'] ?? 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slug' => 'The slug has already been taken.',
            ]);
        }
    }
}
