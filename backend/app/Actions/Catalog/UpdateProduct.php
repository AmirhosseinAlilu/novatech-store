<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Update a product's own fields and its taxonomy links.
 *
 * Variants are deliberately NOT touched here. They have their own endpoints
 * because a variant carries a SKU and a price, and rewriting that set inside a
 * general product update is how a budget edit silently changes what customers
 * are charged.
 *
 * The transaction is about the pivots: a product's categories, axes and
 * descriptive specs are three separate tables, and a failure halfway would
 * leave the product filed differently from what the admin asked for.
 *
 * As everywhere in the catalog, a field that was not sent is left alone, and
 * the slug only changes when the request carries one.
 */
final class UpdateProduct
{
    /**
     * @param  array{
     *     name?: string,
     *     slug?: string|null,
     *     brand_id?: int|null,
     *     short_description?: string|null,
     *     description?: string|null,
     *     status?: string,
     *     is_featured?: bool,
     *     category_ids?: list<int>,
     *     attribute_ids?: list<int>,
     *     descriptive_value_ids?: list<int>
     * }  $data
     */
    public function execute(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $product->fill(Arr::only($data, [
                'name',
                'brand_id',
                'short_description',
                'description',
                'status',
                'is_featured',
            ]));

            $slug = $data['slug'] ?? null;

            if (is_string($slug) && $slug !== '') {
                $product->slug = $slug;
            }

            $product->save();

            // sync() replaces the whole link set, so only touch a relation the
            // request actually addressed; an omitted key means "leave it".
            if (array_key_exists('category_ids', $data)) {
                $product->categories()->sync($data['category_ids']);
            }

            if (array_key_exists('attribute_ids', $data)) {
                $product->attributes()->sync($data['attribute_ids']);
            }

            if (array_key_exists('descriptive_value_ids', $data)) {
                $product->descriptiveValues()->sync($data['descriptive_value_ids']);
            }

            return $product;
        });
    }
}
