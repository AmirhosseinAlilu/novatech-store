import { useEffect, useMemo, useRef } from 'react';
import { cn } from '@/lib/cn';
import { useProducts, useProductFilters, productKeys } from '../queries';
import { productsApi } from '../api';
import { queryClient } from '@/lib/queryClient';
import { useProductFilters as useUrlFilters } from '../useProductFilters';
import { ProductCard } from './ProductCard';
import { ProductCardSkeleton } from './ProductCardSkeleton';
import { FiltersSidebar } from './FiltersSidebar';
import { SortControl } from './SortControl';
import { MobileFilters } from './MobileFilters';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Pagination } from '@/components/common/Pagination';
import { Container } from '@/components/layout/Container';
import { formatNumber } from '@/lib/formatters';
import { PackageOpen } from 'lucide-react';

interface Props {
  scope: 'listing' | 'category' | 'search';
  category?: string;
}

/**
 * The listing — the storefront's product grid, used by /products,
 * /category/:slug and /search with only a scope difference.
 *
 * Every decision about what is on the page is the URL's: the hook parses it,
 * the query fetches it, the grid renders it. A change to a filter writes the
 * URL once; a back button undoes it; a refresh lands on the same grid.
 *
 * The facet request is a separate query so the grid is never blocked by the
 * sidebar's counts. `placeholderData` keeps the previous page while the new
 * one lands so the grid does not flash to skeletons on every filter click.
 */
export function ProductListingView({ scope, category }: Props) {
  const { filters, queryParams, setFilter, toggleAttrValue, clearAll, activeChips } = useUrlFilters();

  // Category is part of the query, not a free param — the scope decides it.
  const params = useMemo(
    () => (scope === 'category' && category ? { ...queryParams, category } : queryParams),
    [scope, category, queryParams],
  );

  const { data, isPending, isError, isPlaceholderData, refetch } = useProducts(params);
  const { data: facets } = useProductFilters(params);

  const prevPage = useRef(filters.page);
  useEffect(() => {
    if (prevPage.current !== filters.page) {
      prevPage.current = filters.page;
      document.getElementById('listing-top')?.scrollIntoView({ behavior: 'smooth' });
    }
  }, [filters.page]);

  // Deferred background prefetch: fetch next page shortly after page 1 settles
  // so pagination feels instant without starving initial grid/image bandwidth.
  useEffect(() => {
    if (!data || data.meta.current_page >= data.meta.last_page) return;
    const nextPage = data.meta.current_page + 1;
    const timer = window.setTimeout(() => {
      queryClient.prefetchQuery({
        queryKey: productKeys.list({ ...params, page: nextPage }),
        queryFn: () => productsApi.list({ ...params, page: nextPage }),
        staleTime: 5 * 60_000,
      });
    }, 600);
    return () => window.clearTimeout(timer);
  }, [data, params]);

  const showSkeleton = isPending;

  return (
    <Container className="py-6">
      <div id="listing-top" className="flex flex-col gap-6 lg:flex-row">
        <aside className="hidden w-64 shrink-0 lg:block" aria-label="Filters">
          <FiltersSidebar
            facets={facets?.data ?? undefined}
            filters={filters}
            onFilterChange={setFilter}
            onAttrToggle={toggleAttrValue}
            isLoading={facets === undefined}
          />
        </aside>

        <div className="min-w-0 flex-1">
          <div className="mb-4 flex items-center justify-between gap-4">
            <div className="flex items-center gap-3">
              <MobileFilters
                facets={facets?.data ?? undefined}
                filters={filters}
                onFilterChange={setFilter}
                onAttrToggle={toggleAttrValue}
              />
              <SortControl
                value={filters.sort ?? (scope === 'search' ? 'relevance' : 'newest')}
                onChange={(sort) => setFilter('sort', sort)}
                scope={scope}
              />
            </div>

            <p className="text-sm text-neutral-500" aria-live="polite">
              {data && `${formatNumber(data.meta.total)} products`}
            </p>
          </div>

          {activeChips.length > 0 && (
            <div className="mb-4 flex flex-wrap gap-2" aria-label="Active filters">
              {activeChips.map((chip) => (
                <button
                  key={chip.key}
                  type="button"
                  onClick={chip.onRemove}
                  className="inline-flex items-center gap-1 rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700 transition-colors hover:bg-brand-100"
                >
                  {chip.label}
                  <span aria-hidden="true">×</span>
                </button>
              ))}
              <button
                type="button"
                onClick={clearAll}
                className="text-xs text-neutral-500 underline transition-colors hover:text-neutral-700"
              >
                Clear all
              </button>
            </div>
          )}

          {isError ? (
            <ErrorState
              title="Failed to load products"
              description="Unable to reach the server. Please try again."
              onRetry={() => refetch()}
            />
          ) : data && data.data && data.data.length === 0 ? (
            <EmptyState
              title="No products found"
              description="Try adjusting your filters or searching with different keywords."
              icon={<PackageOpen className="size-16" />}
              action={
                <button
                  type="button"
                  onClick={clearAll}
                  className="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-700"
                >
                  Clear Filters
                </button>
              }
            />
          ) : (
            <div
              aria-busy={isPlaceholderData}
              className={cn(
                'grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4',
                isPlaceholderData && 'opacity-60',
              )}
            >
              {showSkeleton
                ? Array.from({ length: 8 }, (_, i) => <ProductCardSkeleton key={i} />)
                : data?.data?.map((product, index) => (
                    <ProductCard key={product.id} product={product} eager={index < 8} />
                  ))}
            </div>
          )}

          {data && data.meta.last_page > 1 && (
            <div className="mt-8">
              <Pagination currentPage={data.meta.current_page} lastPage={data.meta.last_page} />
            </div>
          )}
        </div>
      </div>
    </Container>
  );
}
