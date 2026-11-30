<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Store an uploaded image for a product or one of its variants.
 *
 * The order of operations is the whole point of this class. The file is written
 * first and the database row second, never the other way round: a row pointing
 * at a file that does not exist is a broken page for every customer, while a
 * file with no row is invisible and costs only disk. If the row fails to write,
 * the file is removed and the original error is re-raised — so a failed upload
 * leaves nothing behind on either side.
 *
 * Nothing the client sends decides *where* the file goes:
 *
 *   - the storage key is built here from the product's own id and a ULID;
 *   - the extension is taken from the file's detected type, then checked
 *     against the configured allow-list, so a `.php` masquerading as a JPEG
 *     is rejected rather than written to a predictable path;
 *   - the filename in the multipart request is never used, in any form.
 *
 * All metadata is read from the bytes themselves — dimensions via
 * getimagesize(), MIME via finfo, size via the filesystem — before the upload
 * is handed to the disk, so nothing depends on the temporary file surviving the
 * write.
 *
 * The disk is whatever `catalog.images.disk` names, so the deployment decides
 * between local and object storage without a code change. Absolute filesystem
 * paths never leave this class — the row stores a disk-relative key, and
 * `ProductImage::publicUrl()` asks the disk for a URL afterwards.
 */
final class UploadProductImage
{
    private const MAX_PIXELS = 30_000_000;

    /**
     * @param  array{alt_text?: string|null, position?: int|null, is_primary?: bool}  $data
     *
     * @throws ValidationException when the file is not an allowed image type.
     * @throws RuntimeException when the file cannot be written to the disk.
     */
    public function execute(
        Product $product,
        UploadedFile $file,
        array $data = [],
        ?ProductVariant $variant = null,
    ): ProductImage {
        // getimagesize() re-parses the bytes, so it also confirms this is
        // genuinely an image and not merely a file that claimed to be one.
        $dimensions = @getimagesize($file->getRealPath());

        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw ValidationException::withMessages([
                'image' => 'The file is not a readable image.',
            ]);
        }

        if (($dimensions[0] * $dimensions[1]) > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                'image' => 'The image dimensions exceed the allowed limit.',
            ]);
        }

        $extension = strtolower((string) $file->extension());
        $allowed = config('catalog.images.allowed_mimes');

        if (! in_array($extension, $allowed, true)) {
            throw ValidationException::withMessages([
                'image' => 'The image must be a file of type: '.implode(', ', $allowed).'.',
            ]);
        }

        $mime = (string) ($dimensions['mime'] ?? '');
        $reencodedBytes = $this->reencodeCleanImage($file, $mime, $dimensions[0], $dimensions[1]);

        $disk = config('catalog.images.disk');
        $directory = "catalog/products/{$product->id}";
        $filename = Str::lower((string) Str::ulid()).'.'.$extension;
        $path = "{$directory}/{$filename}";

        $detected = [
            'mime' => $mime !== '' ? $mime : $file->getMimeType(),
            'size_bytes' => strlen($reencodedBytes),
            'width' => $dimensions[0],
            'height' => $dimensions[1],
        ];

        $stored = Storage::disk($disk)->put($path, $reencodedBytes);

        if ($stored === false) {
            throw new RuntimeException('The uploaded image could not be stored.');
        }

        try {
            return $this->write($product, $variant, $data, $disk, $path, $detected);
        } catch (Throwable $e) {
            // The file outlived the row it was meant for; remove it so a failed
            // request does not quietly fill the disk.
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }

    /**
     * Re-encode image bytes via GD to strip EXIF metadata and trailing payloads.
     */
    private function reencodeCleanImage(UploadedFile $file, string $mime, int $width, int $height): string
    {
        $realPath = $file->getRealPath();
        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            'image/gif' => @imagecreatefromgif($realPath),
            default => false,
        };

        if (! ($source instanceof GdImage)) {
            throw ValidationException::withMessages([
                'image' => 'The file is not a readable image.',
            ]);
        }

        $clean = null;
        try {
            if ($mime === 'image/gif') {
                ob_start();
                imagegif($source);
                return (string) ob_get_clean();
            }

            $clean = imagecreatetruecolor($width, $height);
            imagealphablending($clean, false);
            imagesavealpha($clean, true);
            $transparent = imagecolorallocatealpha($clean, 255, 255, 255, 127);
            imagefilledrectangle($clean, 0, 0, $width, $height, $transparent);
            imagecopy($clean, $source, 0, 0, 0, 0, $width, $height);

            ob_start();
            match ($mime) {
                'image/jpeg' => imagejpeg($clean, null, 90),
                'image/png' => imagepng($clean, null, 6),
                'image/webp' => imagewebp($clean, null, 90),
            };
            return (string) ob_get_clean();
        } finally {
            if ($clean instanceof GdImage) {
                imagedestroy($clean);
            }
            imagedestroy($source);
        }
    }

    /**
     * @param  array{alt_text?: string|null, position?: int|null, is_primary?: bool}  $data
     * @param  array{mime: string|null, size_bytes: int|false, width: int, height: int}  $detected
     */
    private function write(
        Product $product,
        ?ProductVariant $variant,
        array $data,
        string $disk,
        string $path,
        array $detected,
    ): ProductImage {
        $storage = Storage::disk($disk);
        $isPrimary = (bool) ($data['is_primary'] ?? false);

        $image = new ProductImage([
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'path' => $path,
            'disk' => $disk,
            'alt_text' => $data['alt_text'] ?? null,
            // The stored copy is authoritative; the values read off the upload
            // are only a fallback for a disk that cannot report them.
            'mime' => $storage->mimeType($path) ?: $detected['mime'],
            'width' => $detected['width'],
            'height' => $detected['height'],
            'size_bytes' => $storage->size($path) ?: ($detected['size_bytes'] ?: null),
            'position' => $data['position'] ?? $this->nextPosition($product, $variant),
            'is_primary' => $isPrimary,
        ]);

        $image->save();

        if ($isPrimary) {
            $this->clearOtherPrimaries($product, $variant, $image);
        }

        return $image;
    }

    /**
     * Append to the end of the gallery rather than colliding at position 0 with
     * whatever is already there.
     */
    private function nextPosition(Product $product, ?ProductVariant $variant): int
    {
        return (int) $product->images()
            ->where('variant_id', $variant?->id)
            ->max('position') + 1;
    }

    /**
     * One primary per gallery. A variant's gallery and the product's own
     * gallery are separate, so promoting a variant's shot does not demote the
     * product's main image.
     */
    private function clearOtherPrimaries(Product $product, ?ProductVariant $variant, ProductImage $image): void
    {
        ProductImage::query()
            ->where('product_id', $product->id)
            ->where('variant_id', $variant?->id)
            ->whereKeyNot($image->id)
            ->update(['is_primary' => false]);
    }
}
