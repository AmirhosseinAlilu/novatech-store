<?php

namespace App\Services\Reviews;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The untrusted-image pipeline — validate, verify content, re-encode,
 * store.
 *
 * A client-supplied filename or MIME type is never trusted: the content is
 * what matters. Each image is re-encoded through GD (WebP when available,
 * else JPEG) which strips EXIF, GPS, and any embedded payload, resized to
 * bounds, and stored on the public disk under a random server-side name —
 * no caller ever reaches the original bytes.
 *
 * The whole batch is all-or-nothing: one bad file means every file written
 * for the same review is deleted before the error propagates, so the disk
 * never orphans files.
 */
final class ReviewImageProcessor
{
    /**
     * Process a batch of uploads.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, thumb_path: string, width: int, height: int}>
     * @throws ValidationException with per-image field errors under images.N
     */
    public function process(array $files): array
    {
        $written = [];

        try {
            foreach ($files as $index => $file) {
                $written[] = $this->processOne($file, $index);
            }
        } catch (ValidationException $e) {
            // Roll back what was written — a partial batch is a leak.
            foreach ($written as $row) {
                Storage::disk('public')->delete([$row['path'], $row['thumb_path']]);
            }
            throw $e;
        }

        return $written;
    }

    /**
     * Process one upload.
     */
    private function processOne(UploadedFile $file, int $index): array
    {
        $field = "images.{$index}";

        if (! $file->isValid()) {
            throw ValidationException::withMessages([$field => ['File upload failed.']]);
        }

        if ($file->getSize() > (int) config('shop.reviews.max_image_kb') * 1024) {
            throw ValidationException::withMessages([$field => ['Image file size exceeds the maximum allowed limit.']]);
        }

        // Read the image info BEFORE decoding — a decompression bomb's
        // declared dimensions are the tell, and checking them first means
        // GD never asks for a 25-megapixel buffer.
        $info = @getimagesize($file->getRealPath());
        if ($info === false) {
            throw ValidationException::withMessages([$field => ['The uploaded file is not a valid image.']]);
        }

        [$width, $height] = [$info[0], $info[1]];
        $mime = $info['mime'] ?? '';

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages([$field => ['Only JPEG, PNG, or WebP images are allowed.']]);
        }

        $pixels = $width * $height;
        if ($pixels > (int) config('shop.reviews.image_max_pixels')) {
            throw ValidationException::withMessages([$field => ['Image dimensions exceed the maximum allowed limit.']]);
        }

        if (min($width, $height) < (int) config('shop.reviews.image_min_side')) {
            throw ValidationException::withMessages([$field => ['Image dimensions are too small.']]);
        }

        // Decode, resize, re-encode — strips EXIF and embedded payloads.
        $source = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($file->getRealPath()),
            'image/png' => imagecreatefrompng($file->getRealPath()),
            'image/webp' => imagecreatefromwebp($file->getRealPath()),
            default => false,
        };

        if ($source === false) {
            throw ValidationException::withMessages([$field => ['The image file is corrupted or unreadable.']]);
        }

        $maxSide = (int) config('shop.reviews.image_max_side');
        $thumbSide = (int) config('shop.reviews.thumb_side');

        [$resized, $thumb] = [
            $this->resize($source, $width, $height, $maxSide),
            $this->resize($source, $width, $height, $thumbSide),
        ];

        imagedestroy($source);

        $dir = 'reviews/'.now()->format('Y').'/'.now()->format('m');
        $basename = (string) Str::uuid();
        $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
        $path = "{$dir}/{$basename}.{$ext}";
        $thumbPath = "{$dir}/{$basename}-thumb.{$ext}";

        $write = function ($image, string $dest) use ($ext): bool {
            ob_start();
            $ok = $ext === 'webp' ? imagewebp($image, null, 85) : imagejpeg($image, null, 85);
            $data = ob_get_clean();
            if (! $ok || $data === false) {
                return false;
            }
            return Storage::disk('public')->put($dest, $data);
        };

        if (! $write($resized, $path) || ! $write($thumb, $thumbPath)) {
            imagedestroy($resized);
            imagedestroy($thumb);
            throw ValidationException::withMessages([$field => ['Failed to store the processed image.']]);
        }

        imagedestroy($resized);
        imagedestroy($thumb);

        return [
            'path' => $path,
            'thumb_path' => $thumbPath,
            'width' => imagesx($resized) ?: $width,
            'height' => imagesy($resized) ?: $height,
        ];
    }

    /**
     * Scale an image down to a max side, keeping aspect.
     *
     * @return \GdImage
     */
    private function resize(\GdImage $source, int $width, int $height, int $maxSide): \GdImage
    {
        $scale = min(1, $maxSide / max($width, $height));

        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($newW, $newH);
        // Preserve alpha on PNGs — a transparent product shot should not
        // turn black.
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);

        return $resized;
    }
}
