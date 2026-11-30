<?php

namespace App\Actions\Catalog;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Slug;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create a product together with its variants.
 *
 * This is the one catalog write that genuinely spans several tables — the
 * product, its category links, its declared attribute axes, its descriptive
 * specs, and each variant with its own attribute values — so the whole thing
 * runs inside DB::transaction(). A half-created product with no variants would
 * be a product nobody can buy, which is worse than a failed request.
 *
 * The default-variant invariant lives here. Every product has at least one
 * variant and exactly one of them is the default, because ADR-004 makes the
 * variant the sellable unit and a storefront needs a definite target for a
 * bare "add to cart". A request that marks none, or marks several, is
 * normalised to "the first one is the default" rather than rejected — the
 * admin's intent is unambiguous, and a hard failure here would be pedantry.
 *
 * At least one variant is required by StoreProductRequest. Inventing a default
 * variant would mean inventing a price, and a price is the admin's to state.
 */
final class CreateProduct
{
    /**
     * @param  array{
     *     name: string,
     *     slug?: string|null,
     *     brand_id?: int|null,
     *     short_description?: string|null,
     *     description?: string|null,
     *     status?: string,
     *     is_featured?: bool,
     *     category_ids?: list<int>,
     *     attribute_ids?: list<int>,
     *     descriptive_value_ids?: list<int>,
     *     variants: list<array{
     *         sku: string,
     *         barcode?: string|null,
     *         name?: string|null,
     *         price_cents: int,
     *         compare_price_cents?: int|null,
     *         is_default?: bool,
     *         is_active?: bool,
     *         attribute_value_ids?: list<int>
     *     }>
     * }  $data
     *
     * @throws ValidationException when a slug or SKU collides with an existing row.
     */
    public function execute(array $data): Product
    {
        try {
            return DB::transaction(fn (): Product => $this->write($data));
        } catch (UniqueConstraintViolationException $e) {
            // The Form Requests check both of these first, so reaching this
            // means two admins raced. Converting it keeps the contract at 422
            // instead of leaking a 500 with SQL in it — the same treatment
            // RegisterUser gives a duplicate email.
            throw ValidationException::withMessages([
                $this->collidingField($e) => $this->collidingField($e) === 'slug'
                    ? 'The slug has already been taken.'
                    : 'One of the SKUs has already been taken.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(array $data): Product
    {
        $product = new Product([
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: Slug::unique(Product::class, $data['name']),
            'brand_id' => $data['brand_id'] ?? null,
            'short_description' => $data['short_description'] ?? null,
            'description' => $data['description'] ?? null,
            'status' => $data['status'] ?? ProductStatus::Draft->value,
            'is_featured' => $data['is_featured'] ?? false,
        ]);

        $product->save();

        $product->categories()->sync($data['category_ids'] ?? []);
        $product->attributes()->sync($data['attribute_ids'] ?? []);
        $product->descriptiveValues()->sync($data['descriptive_value_ids'] ?? []);

        $this->createVariants($product, $data['variants']);

        return $product;
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     */
    private function createVariants(Product $product, array $variants): void
    {
        $defaultTaken = false;

        foreach ($variants as $variantData) {
            $isDefault = (bool) ($variantData['is_default'] ?? false) && ! $defaultTaken;
            $defaultTaken = $defaultTaken || $isDefault;

            $variant = new ProductVariant([
                'product_id' => $product->id,
                'sku' => $variantData['sku'],
                'barcode' => $variantData['barcode'] ?? null,
                'name' => $variantData['name'] ?? null,
                'price_cents' => $variantData['price_cents'],
                'compare_price_cents' => $variantData['compare_price_cents'] ?? null,
                'is_default' => $isDefault,
                'is_active' => $variantData['is_active'] ?? true,
            ]);

            $variant->save();
            $variant->attributeValues()->sync($variantData['attribute_value_ids'] ?? []);
        }

        // Nobody claimed the default, so the first variant takes it.
        if (! $defaultTaken) {
            $product->variants()->orderBy('id')->first()?->update(['is_default' => true]);
        }
    }

    private function collidingField(UniqueConstraintViolationException $e): string
    {
        return str_contains($e->getMessage(), 'sku') ? 'variants' : 'slug';
    }
}
