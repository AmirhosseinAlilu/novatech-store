<?php

namespace App\Actions\Catalog;

use App\Models\Category;
use Illuminate\Validation\ValidationException;

/**
 * Remove a category.
 *
 * The delete is soft, but two cases are refused outright rather than left to
 * produce a broken tree:
 *
 *   - a category with subcategories would strand them under a parent nobody can
 *     see, so the subtree must be resolved first;
 *   - a category with products would leave those products filed somewhere
 *     invisible.
 *
 * The Phase 4 brief is explicit that a delete must not cascade through a
 * product tree, and refusing with a clear 422 is the honest version of that:
 * the admin is told what to move rather than finding out later that half the
 * catalogue vanished.
 */
final class DeleteCategory
{
    public function execute(Category $category): void
    {
        if ($category->children()->exists()) {
            throw ValidationException::withMessages([
                'id' => 'This category still has subcategories. Move or delete them first.',
            ]);
        }

        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'id' => 'This category still has products. Move them to another category first.',
            ]);
        }

        $category->delete();
    }
}
