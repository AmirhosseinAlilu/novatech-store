<?php

namespace App\Actions\Catalog;

use App\Models\ProductImage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Edit an image's metadata: alt text, gallery position, primary flag.
 *
 * The primary flag is exclusive within a gallery, and only within a gallery —
 * a variant's shots and the product's own gallery are two separate sets, so
 * promoting a variant's image must not demote the product's main one. The
 * promotion therefore runs in a transaction: clearing the siblings and setting
 * this one are a single change, and a failure between them would leave the
 * gallery with no primary at all.
 *
 * Nothing here touches the stored file. The bytes are addressed by the path the
 * row already holds, and that path is never client-supplied.
 *
 * As everywhere in the catalog, a field that was not sent is left alone. That
 * matters most for `is_primary`, where "absent" means "leave the gallery as it
 * is" and is not the same request as an explicit `false`.
 */
final class UpdateProductImage
{
    /**
     * @param  array{alt_text?: string|null, position?: int, is_primary?: bool}  $data
     */
    public function execute(ProductImage $image, array $data): ProductImage
    {
        return DB::transaction(function () use ($image, $data): ProductImage {
            $image->fill(Arr::only($data, ['alt_text', 'position', 'is_primary']));
            $image->save();

            // Only a promotion needs the siblings rewritten. Demoting an image
            // leaves the gallery without a primary, which is a state a listing
            // already handles — it falls back to the first image by position.
            if ($image->is_primary) {
                $this->clearOtherPrimaries($image);
            }

            return $image;
        });
    }

    /**
     * One primary per gallery, matching UploadProductImage's rule exactly.
     */
    private function clearOtherPrimaries(ProductImage $image): void
    {
        ProductImage::query()
            ->where('product_id', $image->product_id)
            ->where('variant_id', $image->variant_id)
            ->whereKeyNot($image->id)
            ->update(['is_primary' => false]);
    }
}
