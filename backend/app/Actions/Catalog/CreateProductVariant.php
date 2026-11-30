<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Add a variant to an existing product.
 *
 * Two tables are written — the variant and its attribute values — so this runs
 * in a transaction. A variant with no attribute values is still valid (it is
 * simply the only way to buy that product), but a variant whose half-written
 * value set made it collide with a sibling would not be.
 *
 * The default flag is normalised here rather than trusted: marking this variant
 * default clears every other, and if the product somehow had no default at all,
 * this variant takes it. That is what keeps "exactly one default per product"
 * true — an invariant no plain unique index can express, since the rule is
 * about the rows *within one product*.
 */
final class CreateProductVariant
{
    /**
     * @param  array{
     *     sku: string,
     *     barcode?: string|null,
     *     name?: string|null,
     *     price_cents: int,
     *     compare_price_cents?: int|null,
     *     is_default?: bool,
     *     is_active?: bool,
     *     attribute_value_ids?: list<int>
     * }  $data
     *
     * @throws ValidationException when the SKU or barcode already exists.
     */
    public function execute(Product $product, array $data): ProductVariant
    {
        try {
            return DB::transaction(function () use ($product, $data): ProductVariant {
                $wantsDefault = (bool) ($data['is_default'] ?? false);

                $variant = new ProductVariant([
                    'product_id' => $product->id,
                    'sku' => $data['sku'],
                    'barcode' => $data['barcode'] ?? null,
                    'name' => $data['name'] ?? null,
                    'price_cents' => $data['price_cents'],
                    'compare_price_cents' => $data['compare_price_cents'] ?? null,
                    'is_default' => $wantsDefault,
                    'is_active' => $data['is_active'] ?? true,
                ]);

                // Saved before the default is cleared, so a failure here cannot
                // leave the product with no default variant.
                $variant->save();

                $variant->attributeValues()->sync($data['attribute_value_ids'] ?? []);

                $this->settleDefault($product, $variant, $wantsDefault);

                return $variant;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                str_contains($e->getMessage(), 'barcode') ? 'barcode' : 'sku' => str_contains($e->getMessage(), 'barcode')
                    ? 'The barcode has already been taken.'
                    : 'The SKU has already been taken.',
            ]);
        }
    }

    private function settleDefault(Product $product, ProductVariant $variant, bool $wantsDefault): void
    {
        if ($wantsDefault) {
            $product->variants()->whereKeyNot($variant->id)->update(['is_default' => false]);

            return;
        }

        if (! $product->variants()->where('is_default', true)->exists()) {
            $variant->update(['is_default' => true]);
        }
    }
}
