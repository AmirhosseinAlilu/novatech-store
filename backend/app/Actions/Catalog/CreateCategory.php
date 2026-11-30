<?php

namespace App\Actions\Catalog;

use App\Models\Category;
use App\Support\Slug;

/**
 * Create a category.
 *
 * The slug is derived from the name when the request did not supply one, and
 * uniqueness is guaranteed by App\Support\Slug before the insert rather than
 * discovered by failing the unique index.
 *
 * The proposed parent has already been checked for existence and for cycles by
 * StoreCategoryRequest — this Action writes what it is given.
 */
final class CreateCategory
{
    /**
     * @param  array{name: string, slug?: string|null, parent_id?: int|null, description?: string|null, is_active?: bool, sort_order?: int}  $data
     */
    public function execute(array $data): Category
    {
        $category = new Category([
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: Slug::unique(Category::class, $data['name']),
            'parent_id' => $data['parent_id'] ?? null,
            'description' => $data['description'] ?? null,
            'image_path' => $data['image_path'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        // One table, so no DB::transaction() — see the transaction convention in
        // docs/architecture/backend.md. It would buy nothing here.
        $category->save();

        return $category;
    }
}
