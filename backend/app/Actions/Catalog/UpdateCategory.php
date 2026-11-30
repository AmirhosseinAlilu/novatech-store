<?php

namespace App\Actions\Catalog;

use App\Models\Category;
use Illuminate\Support\Arr;

/**
 * Update a category.
 *
 * Only the fields that were actually sent are touched. That matters for
 * `parent_id`, which is nullable: a request that omits it leaves the category
 * where it is, while a request that sends `parent_id: null` deliberately
 * promotes it to a root. Treating "absent" and "null" the same would make it
 * impossible to move a subcategory to the top level.
 *
 * The slug is only rewritten when the request carries one. Renaming a category
 * therefore does not silently change its URL — which would break every saved
 * link and every search-engine result pointing at it.
 */
final class UpdateCategory
{
    /**
     * @param  array{name?: string, slug?: string|null, parent_id?: int|null, description?: string|null, is_active?: bool, sort_order?: int}  $data
     */
    public function execute(Category $category, array $data): Category
    {
        $category->fill(Arr::only($data, [
            'name',
            'parent_id',
            'description',
            'image_path',
            'is_active',
            'sort_order',
        ]));

        $slug = $data['slug'] ?? null;

        if (is_string($slug) && $slug !== '') {
            $category->slug = $slug;
        }

        // One table, so no transaction. The parent was validated for existence
        // and for cycles by UpdateCategoryRequest before we got here.
        $category->save();

        return $category;
    }
}
