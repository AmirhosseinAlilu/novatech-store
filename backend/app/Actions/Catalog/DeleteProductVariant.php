<?php

namespace App\Actions\Catalog;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remove a variant.
 *
 * Two rules apply, both about never leaving a product in a state the storefront
 * cannot describe:
 *
 *   - the last variant is refused. Under ADR-004 the variant is the sellable
 *     unit, so a product with none is a product nobody can buy; the admin
 *     should archive the product instead of stripping it bare.
 *   - removing the default promotes the next active sibling, so the invariant
 *     "every product has exactly one default variant" survives the delete.
 *
 * The row is soft-deleted, which also keeps its SKU reserved — a historical
 * order line may still name it.
 *
 * Images attached to this variant are deliberately left alone. Their
 * variant_id points at a row that is now hidden, so `$image->variant` reads as
 * null while the image itself remains a perfectly good product image. Deleting
 * media as a side effect of a variant edit would destroy files an admin never
 * asked to remove.
 */
final class DeleteProductVariant
{
    public function execute(ProductVariant $variant): void
    {
        if ($variant->product->variants()->whereKeyNot($variant->id)->doesntExist()) {
            throw ValidationException::withMessages([
                'id' => 'This is the product\'s only variant. Archive the product instead of deleting its last way to be bought.',
            ]);
        }

        DB::transaction(function () use ($variant): void {
            $wasDefault = $variant->is_default;

            $variant->delete();

            if (! $wasDefault) {
                return;
            }

            $promoted = $variant->product->variants()
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->first();

            $promoted?->update(['is_default' => true]);
        });
    }
}
