<?php

namespace App\Actions\Catalog;

use App\Models\ProductImage;
use Illuminate\Support\Facades\Storage;

/**
 * Remove a product image, row and file together.
 *
 * The row is soft-deleted, the same as every other catalogue delete, so the
 * metadata survives for audit. The file itself is only unlinked once nothing
 * else points at it — the check deliberately includes trashed rows, because two
 * records sharing one storage key is a situation the guard is here to survive,
 * not one it should quietly corrupt.
 *
 * Removing an image that happened to be the primary needs no promotion:
 * `Product::primaryImage()` already orders by `is_primary` first and falls back
 * to position, so the next image in line becomes the main one on its own.
 *
 * Known limitation: restoring a soft-deleted image returns its metadata but not
 * its bytes. There is no file-level undo in this phase; recovering the original
 * means restoring from a backup. Physical cleanup of files that no row mentions
 * is likewise out of scope here.
 */
final class DeleteProductImage
{
    public function execute(ProductImage $image): void
    {
        $disk = $image->disk;
        $path = $image->path;

        $image->delete();

        // Only live rows count as still holding a reference — a trashed row
        // means its owner decided the file can go whenever the last live
        // reference does.
        $stillReferenced = ProductImage::query()
            ->where('disk', $disk)
            ->where('path', $path)
            ->whereKeyNot($image->id)
            ->exists();

        if ($stillReferenced) {
            return;
        }

        // Best effort: the record is already gone, and failing the request now
        // would tell the admin their delete did not happen when it did.
        Storage::disk($disk)->delete($path);
    }
}
