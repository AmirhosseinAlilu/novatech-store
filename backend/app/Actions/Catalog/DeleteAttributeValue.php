<?php

namespace App\Actions\Catalog;

use App\Models\AttributeValue;
use Illuminate\Validation\ValidationException;

/**
 * Remove an attribute value.
 *
 * The delete is real, not soft — AttributeValue carries no `deleted_at`,
 * because the dictionary is configuration rather than history (see the model).
 * The row is only removed once nothing is using it: a value assigned to a
 * variant or a product is still part of how that row is described, and both
 * pivot tables are ON DELETE RESTRICT so the database would refuse the delete
 * anyway. Checking first turns that into a 422 with a sentence in it.
 *
 * There is a second reason not to be clever here. A variant's identity is the
 * set of values attached to it, so deleting a value out from under a variant
 * would not merely tidy a label — it would change what that SKU *is*.
 */
final class DeleteAttributeValue
{
    public function execute(AttributeValue $value): void
    {
        if ($value->variants()->exists()) {
            throw ValidationException::withMessages([
                'id' => 'This value is used by at least one product variant. Remove it from those variants first.',
            ]);
        }

        if ($value->products()->exists()) {
            throw ValidationException::withMessages([
                'id' => 'This value is used as a specification on at least one product. Remove it from those products first.',
            ]);
        }

        $value->delete();
    }
}
