<?php

namespace App\Actions\Catalog;

use App\Models\Product;

/**
 * Remove a product.
 *
 * The delete is soft, and its variants, images, category links and attribute
 * links are left exactly as they are. Nothing cascades: `products` is the row
 * a customer stops seeing, and every child row stays in place for the same
 * reason — a later order line will reference a variant, and destroying that
 * history to tidy up a listing is not a trade this project makes.
 *
 * A soft-deleted product is invisible to every public query twice over: the
 * model's global soft-delete scope removes it, and the `published` scope would
 * remove it anyway once its status moved off `active`.
 */
final class DeleteProduct
{
    public function execute(Product $product): void
    {
        $product->delete();
    }
}
