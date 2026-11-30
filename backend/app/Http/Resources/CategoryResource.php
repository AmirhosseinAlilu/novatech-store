<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The public shape of a category.
 *
 * As everywhere in this API, the Resource is the only place that decides which
 * columns leave the database, so a column added later stays private until it is
 * named here.
 *
 * One shape serves both the flat admin response and the nested storefront tree.
 * A node carries `children` only when they were actually loaded — in a flat
 * response, and inside self::tree(), the key is simply absent, which is why the
 * tree endpoint is the one that documents `children`.
 *
 * @mixin Category
 */
final class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $siteName = (string) config('app.name', 'NovaTech Store');
        $canonical = "{$frontendUrl}/category/" . rawurlencode($this->slug);

        $attributes = $this->resource instanceof \Illuminate\Database\Eloquent\Model ? $this->resource->getAttributes() : [];
        $description = $attributes['description'] ?? null;
        $imagePath = $attributes['image_path'] ?? null;
        $imageUrl = $this->imageUrl();

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $description,
            'image_path' => $imagePath,
            'image_url' => $imageUrl,
            'is_active' => $this->whenHas('is_active'),
            'sort_order' => $this->whenHas('sort_order'),
            'seo' => [
                'meta_title' => $this->name,
                'meta_description' => $description,
                'canonical_url' => $canonical,
                'og_image' => $imageUrl,
                'title' => "{$this->name} | {$siteName}",
                'description' => $description,
                'canonical' => $canonical,
                'robots' => 'index,follow',
            ],
            'children' => self::collection($this->whenLoaded('children')),
            'created_at' => $this->whenHas('created_at', fn () => $this->created_at?->toISOString()),
            'updated_at' => $this->whenHas('updated_at', fn () => $this->updated_at?->toISOString()),
        ];
    }

    /**
     * Nest one flat, already-ordered category collection into a forest.
     *
     * The tree is assembled in PHP from a single query rather than by recursing
     * through the `children` relation, because Eloquent has no recursive eager
     * load: doing it this way costs one query for the whole tree instead of one
     * per level, and category counts are small and bounded by config.
     *
     * Recursion is safe because the depth is capped when a parent is assigned —
     * a cycle cannot exist in the table (see the category Form Requests).
     *
     * @param  Collection<int, Category>  $categories
     * @return list<array<string, mixed>>
     */
    public static function tree(Collection $categories, ?int $parentId = null): array
    {
        return $categories
            ->where('parent_id', $parentId)
            ->map(fn (Category $category): array => [
                ...(new self($category))->resolve(),
                'children' => self::tree($categories, $category->id),
            ])
            ->values()
            ->all();
    }
}
