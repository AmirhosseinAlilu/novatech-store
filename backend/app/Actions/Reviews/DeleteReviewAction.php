<?php

namespace App\Actions\Reviews;

use App\Models\Review;
use App\Services\Catalog\ProductAggregateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Delete a review — the author's own deletion.
 *
 * Hard delete, so the user can review the product again. The image files
 * are removed only after the commit — deleting them inside the transaction
 * would orphan them on rollback, and the DB delete is idempotent anyway.
 */
final class DeleteReviewAction
{
    public function __construct(
        private readonly ProductAggregateService $aggregates,
    ) {}

    public function execute(Review $review): void
    {
        $paths = $review->images->flatMap(fn ($img): array => [$img->path, $img->thumb_path])->all();
        $product = $review->product;

        DB::transaction(function () use ($review, $product): void {
            $review->delete();
            $this->aggregates->refresh($product);
        });

        // Files removed after commit — a rollback keeps the files, which is
        // safe, while deleting them first would leave the DB pointing at
        // missing paths on failure.
        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }
    }
}
