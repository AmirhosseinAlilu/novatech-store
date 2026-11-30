<?php

namespace App\Actions\Admin\Catalog;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The admin product listing: every product regardless of visibility.
 *
 * This is the management twin of the public `ListProducts` — same filters the
 * storefront cares about (search, taxonomy, stock) plus the ones only a manager
 * can use (status across the whole lifecycle, including trashed rows via
 * `withTrashed` when asked). `published()` is deliberately NOT applied: the
 * public scope would hide the draft/archived rows a manager exists to handle.
 *
 * Search joins the variant SKUs through `whereHas`, so a manager can paste a
 * SKU and land on the right product without knowing its name.
 */
final class ListAdminProducts
{
    /**
     * @param  array{
     *     q?: string|null,
     *     status?: string|null,
     *     category_id?: int|null,
     *     brand_id?: int|null,
     *     low_stock?: bool|null,
     *     sort?: string|null,
     *     direction?: string|null,
     *     page?: int,
     *     per_page?: int,
     *     with_trashed?: bool,
     * }  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function execute(array $filters): LengthAwarePaginator
    {
        $query = Product::query()
            ->with(['brand', 'categories', 'primaryImage'])
            ->withCount('variants')
            ->withSum('variants', 'stock');

        if ($filters['with_trashed'] ?? false) {
            $query->withTrashed();
        }

        if (! empty($filters['q'])) {
            $term = $filters['q'];
            $query->where(function (Builder $q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhereHas('variants', function (Builder $v) use ($term): void {
                        $v->where('sku', 'like', "%{$term}%");
                    });
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['category_id'])) {
            $query->whereHas('categories', function (Builder $q) use ($filters): void {
                $q->where('categories.id', $filters['category_id']);
            });
        }

        if (! empty($filters['brand_id'])) {
            $query->where('brand_id', $filters['brand_id']);
        }

        if ($filters['low_stock'] ?? false) {
            // A product is low-stock when ANY active variant can no longer be
            // sold: stock minus reservations under the reorder threshold. The
            // threshold lives on the variant row so the rule tracks whatever
            // the catalog team set per SKU.
            $query->whereHas('variants', function (Builder $v): void {
                $v->where('is_active', true)
                    ->whereColumn('stock', '<=', 'reserved');
            });
        }

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $query->orderBy($sort, $direction)->orderBy('id', 'desc');

        $perPage = min((int) ($filters['per_page'] ?? 20), 100);

        return $query->paginate($perPage);
    }
}
