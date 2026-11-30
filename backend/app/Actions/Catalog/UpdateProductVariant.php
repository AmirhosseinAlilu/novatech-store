<?php

namespace App\Actions\Catalog;

use App\Models\ProductVariant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update an existing variant.
 *
 * A variant is never moved to another product. Changing `product_id` would
 * orphan the images pointing at this variant, invalidate the attribute values
 * that were validated against the old product's declared axes, and quietly
 * rewrite what a past order referenced. Creating a variant on the right product
 * and deactivating this one is the correct move.
 *
 * The default flag is handled as a one-way promotion: setting it true clears
 * the sibling that held it, but setting it false does nothing, because clearing
 * it outright would leave the product with no default at all. Demoting a
 * default means promoting another variant instead.
 */
final class UpdateProductVariant
{
    /**
     * @param  array{
     *     sku?: string,
     *     barcode?: string|null,
     *     name?: string|null,
     *     price_cents?: int,
     *     compare_price_cents?: int|null,
     *     is_default?: bool,
     *     is_active?: bool,
     *     attribute_value_ids?: list<int>
     * }  $data
     *
     * @throws ValidationException when the SKU or barcode collides with another variant.
     */
    public function execute(ProductVariant $variant, array $data): ProductVariant
    {
        try {
            return DB::transaction(function () use ($variant, $data): ProductVariant {
                $variant->fill(Arr::only($data, [
                    'sku',
                    'barcode',
                    'name',
                    'price_cents',
                    'compare_price_cents',
                    'is_active',
                ]));

                $variant->save();

                if (array_key_exists('attribute_value_ids', $data)) {
                    $variant->attributeValues()->sync($data['attribute_value_ids']);
                }

                if (($data['is_default'] ?? false) === true) {
                    $variant->product->variants()
                        ->whereKeyNot($variant->id)
                        ->update(['is_default' => false]);

                    $variant->update(['is_default' => true]);
                }

                return $variant;
            });
        } catch (UniqueConstraintViolationException $e) {
            $field = str_contains($e->getMessage(), 'barcode') ? 'barcode' : 'sku';

            throw ValidationException::withMessages([
                $field => $field === 'barcode'
                    ? 'The barcode has already been taken.'
                    : 'The SKU has already been taken.',
            ]);
        }
    }
}
