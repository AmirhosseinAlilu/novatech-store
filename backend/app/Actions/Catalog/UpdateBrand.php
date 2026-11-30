<?php

namespace App\Actions\Catalog;

use App\Models\Brand;
use Illuminate\Support\Arr;

/**
 * Update a brand.
 *
 * Same two rules as every catalog update: only the fields actually sent are
 * touched, and the slug is rewritten only when the request carries one, so
 * renaming a brand does not silently move its URL.
 *
 * `logo_path` is not accepted — see CreateBrand.
 */
final class UpdateBrand
{
    /**
     * @param  array{name?: string, slug?: string|null, description?: string|null, website_url?: string|null, is_active?: bool, sort_order?: int}  $data
     */
    public function execute(Brand $brand, array $data): Brand
    {
        $brand->fill(Arr::only($data, [
            'name',
            'description',
            'website_url',
            'is_active',
            'sort_order',
        ]));

        $slug = $data['slug'] ?? null;

        if (is_string($slug) && $slug !== '') {
            $brand->slug = $slug;
        }

        $brand->save();

        return $brand;
    }
}
