<?php

namespace App\Services\Reviews;

use App\Enums\ReviewStatus;
use App\Models\Product;

/**
 * The public review summary for a product — what the listing and the
 * section header show.
 *
 * Cached against the catalog cache version, so a new approved review or a
 * price change invalidates it the same way the listing does. Only approved
 * reviews count — a pending or rejected review never moves a number the
 * customer can see.
 */
final class ReviewSummaryService
{
    /**
     * @return array{average: float|null, count: int, distribution: array<int,int>, verified_count: int, with_images_count: int}
     */
    public function forProduct(Product $product): array
    {
        $key = "summary:{$product->id}";

        return \App\Support\CacheVersion::remember('catalog', $key, function () use ($product): array {
            $stats = $product->reviews()
                ->approved()
                ->selectRaw('
                    ROUND(AVG(rating), 2) as average,
                    COUNT(*) as count,
                    SUM(CASE WHEN is_verified_purchase THEN 1 ELSE 0 END) as verified_count,
                    SUM(CASE WHEN EXISTS (SELECT 1 FROM review_images WHERE review_id = reviews.id) THEN 1 ELSE 0 END) as with_images_count
                ')
                ->first();

            $raw = $product->reviews()
                ->approved()
                ->selectRaw('rating, COUNT(*) as n')
                ->groupBy('rating')
                ->pluck('n', 'rating')
                ->map(fn ($v) => (int) $v)
                ->all();

            // Fill all five buckets — a missing rating is a zero, not an
            // absent key, so the frontend's bars never see a hole.
            $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
            foreach ($raw as $rating => $n) {
                $distribution[(int) $rating] = $n;
            }

            return [
                'average' => $stats->average !== null ? (float) $stats->average : null,
                'count' => (int) $stats->count,
                'distribution' => $distribution,
                'verified_count' => (int) $stats->verified_count,
                'with_images_count' => (int) $stats->with_images_count,
            ];
        });
    }
}
