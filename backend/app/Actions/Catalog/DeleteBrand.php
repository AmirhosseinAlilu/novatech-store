<?php

namespace App\Actions\Catalog;

use App\Models\Brand;

/**
 * Remove a brand.
 *
 * Deleting is soft and its products are left alone on purpose.
 *
 * `products.brand_id` is ON DELETE SET NULL, but that only fires on a hard
 * delete; after a soft delete the column still points at the row. The
 * `brand()` relation excludes trashed rows, so the affected products simply
 * read as brandless — which is exactly the outcome the schema was designed to
 * produce, and the reason a brand is never allowed to take its products with
 * it.
 */
final class DeleteBrand
{
    public function execute(Brand $brand): void
    {
        $brand->delete();
    }
}
