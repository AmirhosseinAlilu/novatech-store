<?php

namespace App\Actions\Catalog;

use App\Models\Brand;
use App\Support\Slug;

/**
 * Create a brand.
 *
 * `logo_path` is deliberately not accepted. Phase 4 ships no brand-logo upload,
 * and letting an admin post a path would mean trusting a client-supplied
 * location — exactly what docs/architecture/security.md forbids. The column
 * exists for the phase that adds real uploads; nothing can write it yet.
 */
final class CreateBrand
{
    /**
     * @param  array{name: string, slug?: string|null, description?: string|null, website_url?: string|null, is_active?: bool, sort_order?: int}  $data
     */
    public function execute(array $data): Brand
    {
        $brand = new Brand([
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: Slug::unique(Brand::class, $data['name']),
            'description' => $data['description'] ?? null,
            'website_url' => $data['website_url'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        // One table, so no transaction (docs/architecture/backend.md).
        $brand->save();

        return $brand;
    }
}
