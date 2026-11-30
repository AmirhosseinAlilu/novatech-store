<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Universal image pipeline for untrusted uploads.
 *
 * Enforces strict decompression-bomb bounds, EXIF and embedded payload stripping
 * via GD re-encoding (WebP default with JPEG fallback), and consistent resizing
 * for profiles (blog, review, product, banner).
 */
final class ImageProcessor
{
    /**
     * Profile definitions with dimensions and size bounds.
     *
     * @var array<string, array{
     *     max_kb: int,
     *     max_side: int,
     *     medium_side?: int,
     *     thumb_side: int,
     *     min_side: int,
     *     max_pixels: int,
     *     folder: string
     * }>
     */
    private const PROFILES = [
        'blog' => [
            'max_kb' => 3072, // 3 MB
            'max_side' => 1600,
            'medium_side' => 800,
            'thumb_side' => 400,
            'min_side' => 200,
            'max_pixels' => 25_000_000,
            'folder' => 'blog',
        ],
        'review' => [
            'max_kb' => 2048, // 2 MB
            'max_side' => 1600,
            'thumb_side' => 400,
            'min_side' => 200,
            'max_pixels' => 25_000_000,
            'folder' => 'reviews',
        ],
        'product' => [
            'max_kb' => 5120, // 5 MB
            'max_side' => 2000,
            'medium_side' => 1000,
            'thumb_side' => 400,
            'min_side' => 200,
            'max_pixels' => 30_000_000,
            'folder' => 'products',
        ],
        'banner' => [
            'max_kb' => 5120, // 5 MB
            'max_side' => 2500,
            'thumb_side' => 600,
            'min_side' => 200,
            'max_pixels' => 30_000_000,
            'folder' => 'banners',
        ],
        'return' => [
            'max_kb' => 5120, // 5 MB
            'max_side' => 2000,
            'thumb_side' => 400,
            'min_side' => 1,
            'max_pixels' => 25_000_000,
            'folder' => 'returns',
        ],
    ];

    /**
     * Get profile specifications.
     *
     * @return array<string, mixed>
     */
    public static function profile(string $name): array
    {
        return self::PROFILES[$name] ?? self::PROFILES['blog'];
    }

    /**
     * Process a single untrusted uploaded image.
     *
     * @return array{
     *     path: string,
     *     medium_path?: string,
     *     thumb_path: string,
     *     width: int,
     *     height: int,
     *     mime: string
     * }
     *
     * @throws ValidationException
     */
    public function process(
        UploadedFile $file,
        string $profile = 'blog',
        string $field = 'image',
        bool $preserveFormat = false,
        ?string $subFolder = null,
    ): array {
        $cfg = self::profile($profile);

        if (! $file->isValid()) {
            throw ValidationException::withMessages([$field => ['The uploaded file is not valid.']]);
        }

        if ($file->getSize() > $cfg['max_kb'] * 1024) {
            throw ValidationException::withMessages([$field => ['Image file size exceeds the maximum allowed limit.']]);
        }

        // Decompression bomb guard: verify dimensions before decoding in memory
        $info = @getimagesize($file->getRealPath());
        if ($info === false) {
            throw ValidationException::withMessages([$field => ['The uploaded file is not a valid image.']]);
        }

        [$srcW, $srcH] = [$info[0], $info[1]];
        $mime = $info['mime'] ?? '';

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages([$field => ['Only JPEG, PNG, or WebP images are allowed.']]);
        }

        if (($srcW * $srcH) > $cfg['max_pixels']) {
            throw ValidationException::withMessages([$field => ['Image dimensions exceed the maximum allowed limit.']]);
        }

        if (min($srcW, $srcH) < $cfg['min_side']) {
            throw ValidationException::withMessages([$field => ['Image dimensions are too small.']]);
        }

        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file->getRealPath()),
            'image/png' => @imagecreatefrompng($file->getRealPath()),
            'image/webp' => @imagecreatefromwebp($file->getRealPath()),
            default => false,
        };

        if ($source === false || ! ($source instanceof GdImage)) {
            throw ValidationException::withMessages([$field => ['The image file could not be processed.']]);
        }

        $writtenPaths = [];
        try {
            $cleanSubFolder = $subFolder !== null
                ? trim(str_replace('..', '', $subFolder), '/')
                : '';
            $folder = $cleanSubFolder !== ''
                ? "{$cfg['folder']}/{$cleanSubFolder}"
                : $cfg['folder'];
            $baseName = Str::random(40);

            if ($preserveFormat) {
                $extension = match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
                $targetMime = $mime;
            } else {
                $extension = function_exists('imagewebp') ? 'webp' : 'jpg';
                $targetMime = $extension === 'webp' ? 'image/webp' : 'image/jpeg';
            }

            // 1. Main image (constrained to max_side)
            [$mainW, $mainH] = $this->calculateDimensions($srcW, $srcH, $cfg['max_side']);
            $mainImg = $this->resize($source, $srcW, $srcH, $mainW, $mainH);
            $mainPath = "{$folder}/{$baseName}.{$extension}";
            $this->saveImage($mainImg, $mainPath, $extension);
            $writtenPaths[] = $mainPath;
            imagedestroy($mainImg);

            // 2. Medium image if profile defines medium_side
            $mediumPath = null;
            if (isset($cfg['medium_side'])) {
                [$medW, $medH] = $this->calculateDimensions($srcW, $srcH, $cfg['medium_side']);
                $medImg = $this->resize($source, $srcW, $srcH, $medW, $medH);
                $mediumPath = "{$folder}/{$baseName}_medium.{$extension}";
                $this->saveImage($medImg, $mediumPath, $extension);
                $writtenPaths[] = $mediumPath;
                imagedestroy($medImg);
            }

            // 3. Thumbnail image
            [$thumbW, $thumbH] = $this->calculateDimensions($srcW, $srcH, $cfg['thumb_side']);
            $thumbImg = $this->resize($source, $srcW, $srcH, $thumbW, $thumbH);
            $thumbPath = "{$folder}/{$baseName}_thumb.{$extension}";
            $this->saveImage($thumbImg, $thumbPath, $extension);
            $writtenPaths[] = $thumbPath;
            imagedestroy($thumbImg);

            imagedestroy($source);

            $result = [
                'path' => $mainPath,
                'thumb_path' => $thumbPath,
                'width' => $mainW,
                'height' => $mainH,
                'mime' => $targetMime,
            ];

            if ($mediumPath !== null) {
                $result['medium_path'] = $mediumPath;
            }

            return $result;
        } catch (\Throwable $e) {
            if ($source instanceof GdImage) {
                imagedestroy($source);
            }
            // Roll back any partially written files to prevent orphaned disk leaks
            if (! empty($writtenPaths)) {
                Storage::disk('public')->delete($writtenPaths);
            }
            throw $e;
        }
    }

    /**
     * Proportional dimension calculation preserving aspect ratio.
     *
     * @return array{0: int, 1: int}
     */
    private function calculateDimensions(int $origW, int $origH, int $maxSide): array
    {
        if ($origW <= $maxSide && $origH <= $maxSide) {
            return [$origW, $origH];
        }

        if ($origW >= $origH) {
            $newW = $maxSide;
            $newH = (int) round(($origH / $origW) * $maxSide);
        } else {
            $newH = $maxSide;
            $newW = (int) round(($origW / $origH) * $maxSide);
        }

        return [max(1, $newW), max(1, $newH)];
    }

    /**
     * Create resized GdImage with true color and transparency preservation.
     */
    private function resize(GdImage $source, int $srcW, int $srcH, int $dstW, int $dstH): GdImage
    {
        $target = imagecreatetruecolor($dstW, $dstH);

        // Alpha channel setup for transparent PNG/WebP
        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 255, 255, 255, 127);
        imagefilledrectangle($target, 0, 0, $dstW, $dstH, $transparent);

        imagecopyresampled($target, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        return $target;
    }

    /**
     * Save GdImage to public disk as WebP, PNG, or JPEG.
     */
    private function saveImage(GdImage $image, string $path, string $extension): void
    {
        ob_start();
        if ($extension === 'webp') {
            imagewebp($image, null, 85);
        } elseif ($extension === 'png') {
            imagepng($image, null, 6);
        } else {
            imagejpeg($image, null, 85);
        }
        $data = (string) ob_get_clean();

        Storage::disk('public')->put($path, $data);
    }
}
