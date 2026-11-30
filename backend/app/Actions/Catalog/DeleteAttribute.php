<?php

namespace App\Actions\Catalog;

use App\Models\Attribute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remove an attribute definition.
 *
 * Nothing that a product depends on is allowed to disappear underneath it, so
 * two cases are refused with a 422 rather than left to the foreign keys:
 *
 *   - a product that declares this attribute as one of its axes would lose the
 *     thing its variants vary along;
 *   - a value of this attribute that is attached to a variant or a product is
 *     still describing that row, and `variant_attribute_values` /
 *     `product_attribute_values` are ON DELETE RESTRICT for exactly this reason.
 *
 * When neither applies the attribute is genuinely unused, and its values go
 * with it. AttributeValue carries no soft delete on purpose — the dictionary is
 * configuration, not history — so those rows are removed outright inside the
 * same transaction that soft-deletes the definition. A half-deleted attribute
 * whose values survived would be a dictionary entry nobody can see and nobody
 * can clean up.
 */
final class DeleteAttribute
{
    public function execute(Attribute $attribute): void
    {
        if ($attribute->products()->exists()) {
            throw ValidationException::withMessages([
                'id' => 'This attribute is declared as an axis by at least one product. Remove it from those products first.',
            ]);
        }

        $valueIds = $attribute->values()->pluck('id');

        if ($valueIds->isNotEmpty() && $this->anyValueInUse($valueIds)) {
            throw ValidationException::withMessages([
                'id' => 'One of this attribute\'s values is used by a variant or a product. Remove those assignments first.',
            ]);
        }

        DB::transaction(function () use ($attribute, $valueIds): void {
            if ($valueIds->isNotEmpty()) {
                $attribute->values()->whereIn('id', $valueIds)->delete();
            }

            $attribute->delete();
        });
    }

    /**
     * @param  Collection<int, int>  $valueIds
     */
    private function anyValueInUse(Collection $valueIds): bool
    {
        return DB::table('variant_attribute_values')->whereIn('attribute_value_id', $valueIds)->exists()
            || DB::table('product_attribute_values')->whereIn('attribute_value_id', $valueIds)->exists();
    }
}
