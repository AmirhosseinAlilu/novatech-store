<?php

namespace App\Rules;

use App\Models\Category;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects a `parent_id` that would put the category tree into an impossible
 * shape.
 *
 * Two things are checked, and only the first is obvious:
 *
 *   1. A category may not be its own parent.
 *   2. A category may not be moved beneath one of its own descendants. This is
 *      the one that actually matters: without it, an admin can walk the tree
 *      into a loop, and every later traversal — the category tree endpoint, the
 *      ancestor walk, a breadcrumb — hangs or recurses forever.
 *
 * The database cannot express either rule: MySQL has no acyclic foreign key,
 * and `CHECK (parent_id <> id)` does not catch a cycle three levels deep. So it
 * is enforced here, at the only place where a proposed parent exists.
 *
 * The walk is bounded by `catalog.max_category_depth` so that a chain that is
 * already broken cannot spin forever. Soft-deleted rows are traversed rather
 * than skipped, because a cycle that passes through a deleted category is still
 * a cycle.
 */
final class ValidCategoryParent implements ValidationRule
{
    /**
     * @param  Category|null  $category  The row being updated; null when creating.
     */
    public function __construct(private readonly ?Category $category = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }

        $parentId = (int) $value;

        if ($this->category !== null && $parentId === $this->category->id) {
            $fail('A category cannot be its own parent.');

            return;
        }

        $maxDepth = (int) config('catalog.max_category_depth');
        $current = $parentId;

        for ($depth = 0; $current !== null; $depth++) {
            if ($depth >= $maxDepth) {
                $fail('The category tree is too deep; choose a parent closer to the root.');

                return;
            }

            if ($this->category !== null && $current === $this->category->id) {
                $fail('A category cannot be moved beneath one of its own descendants.');

                return;
            }

            // withTrashed on purpose: the chain must be walkable even when an
            // ancestor has been soft-deleted, or a cycle could hide behind one.
            $ancestor = Category::withTrashed()->find($current);

            if ($ancestor === null) {
                // Dangling link. The `exists` rule rejects a parent that is not
                // there; nothing further to walk.
                return;
            }

            $current = $ancestor->parent_id;
        }
    }
}
