import { useEffect, useMemo, useState } from 'react';
import { useCompareMatrix } from '@/features/compare/queries';
import { useCompareStore } from '@/stores/compareStore';
import { Seo } from '@/components/common/Seo';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Container } from '@/components/layout/Container';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { SmartImage } from '@/components/common/SmartImage';
import { Price } from '@/components/common/Price';
import { Rating } from '@/components/common/Rating';
import { Ltr } from '@/components/common/Ltr';
import { VisuallyHidden } from '@/components/common/VisuallyHidden';
import { paths } from '@/routes/paths';
import { X } from 'lucide-react';
import { Link } from 'react-router';

/**
 * The compare page — the side-by-side table.
 *
 * The matrix comes from the `/compare` endpoint for the ids the persisted
 * store holds. The table is a real `<table>` — a comparison is tabular data,
 * and a sighted user's row scan is a screen reader's row traversal when the
 * headers are real `<th>` elements instead of styled divs.
 *
 * The first column is sticky so the attribute names stay put while the
 * products scroll, and the "only differences" toggle hides what `is_different
 * === false` so a customer can see at a glance what actually differs.
 * Fewer than two products is not a table — it is an empty state.
 */
export default function ComparePage() {
  const items = useCompareStore((s) => s.items);
  const remove = useCompareStore((s) => s.remove);
  const { data, isPending, isError, refetch } = useCompareMatrix();
  const [onlyDifferences, setOnlyDifferences] = useState(false);

  const matrix = data?.data;

  // Prune stale ids — a product that named nothing is still in the store,
  // and the table should not hold a column for it.
  const missingIds = (data?.meta as { missing_ids?: number[] } | undefined)?.missing_ids;
  useEffect(() => {
    if (missingIds && missingIds.length > 0) {
      for (const id of missingIds) {
        remove(id);
      }
    }
  }, [missingIds, remove]);

  const visibleRows = useMemo(() => {
    if (!matrix) {
      return [];
    }
    return onlyDifferences ? matrix.rows.filter((r) => r.is_different) : matrix.rows;
  }, [matrix, onlyDifferences]);

  return (
    <>
      <Seo title="Compare Products" noindex />
      <Container className="py-6">
        <Breadcrumb
          items={[
            { label: 'Home', href: paths.home() },
            { label: 'Compare' },
          ]}
          className="mb-6"
        />

        <h1 className="mb-6 text-2xl font-bold">Compare Products</h1>

        {items.length < 2 ? (
          <EmptyState
            title="Select products to compare"
            description="Add at least two products to view a side-by-side comparison."
            action={
              <Link to={paths.products()} className="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-700">
                Browse Products
              </Link>
            }
          />
        ) : isError ? (
          <ErrorState
            title="Failed to load comparison"
            description="Could not connect to the server."
            onRetry={() => refetch()}
          />
        ) : isPending ? (
          <div className="flex flex-col gap-4">
            <Skeleton className="h-32 w-full" />
            <Skeleton className="h-64 w-full" />
          </div>
        ) : matrix ? (
          <div className="flex flex-col gap-4">
            <div className="flex items-center justify-between">
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={onlyDifferences}
                  onChange={(e) => setOnlyDifferences(e.target.checked)}
                  className="size-4 rounded border-neutral-300 text-brand-600"
                />
                Show differences only
              </label>

              <Button variant="ghost" size="sm" onClick={() => useCompareStore.getState().clear()}>
                Clear comparison
              </Button>
            </div>

            <div tabIndex={0} aria-label="Product comparison matrix" className="overflow-x-auto rounded-lg border border-neutral-200 bg-white">
              <table className="w-full min-w-[40rem] border-collapse">
                <caption>
                  <VisuallyHidden>Compare products</VisuallyHidden>
                </caption>
                <thead>
                  <tr className="border-b border-neutral-200">
                    <th scope="col" className="sticky start-0 bg-white p-4 text-start align-top">
                      <span className="sr-only">Specification</span>
                    </th>
                    {matrix.products.map((product) => (
                      <th key={product.id} scope="col" className="min-w-48 p-4 text-center align-top">
                        <div className="flex flex-col items-center gap-3">
                          <div className="relative w-full max-w-32">
                            <SmartImage
                              src={product.image?.url ?? '/placeholder.jpg'}
                              alt={product.image?.alt ?? product.name}
                              aspectRatio="1/1"
                              className="w-full rounded-md"
                            />
                            <Button
                              variant="ghost"
                              size="sm"
                              aria-label={`Remove ${product.name}`}
                              onClick={() => remove(product.id)}
                              className="absolute -top-2 -end-2 size-7 rounded-full bg-white p-1 shadow-md"
                            >
                              <X className="size-4" aria-hidden="true" />
                            </Button>
                          </div>
                          <Link
                            to={paths.product(product.slug)}
                            className="line-clamp-2 text-sm font-medium transition-colors hover:text-brand-600"
                          >
                            {product.name}
                          </Link>
                          {product.brand && (
                            <p className="text-xs text-neutral-500">{product.brand}</p>
                          )}
                          <Price price={product.min_price_cents} size="sm" />
                          {product.rating_avg !== null && (
                            <Rating average={product.rating_avg / 10} count={product.rating_count} size="sm" />
                          )}
                        </div>
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-neutral-100">
                  {visibleRows.map((row) => (
                    <tr key={row.key} className="hover:bg-neutral-50">
                      <th scope="row" className="sticky start-0 bg-white p-4 text-start text-sm font-medium">
                        {row.label}
                      </th>
                      {matrix.products.map((product) => {
                        const value = row.values[String(product.id)];
                        return (
                          <td key={product.id} className="p-4 text-center text-sm">
                            {value === null || value === undefined ? (
                              <span className="text-neutral-300" aria-label="Not specified">—</span>
                            ) : row.key === 'price' ? (
                              <Price price={typeof value === 'number' ? value : null} size="sm" />
                            ) : row.key === 'rating' ? (
                              <Rating average={typeof value === 'number' ? value : null} size="sm" />
                            ) : typeof value === 'string' && /^[A-Z0-9-]+$/i.test(value) ? (
                              <Ltr>{value}</Ltr>
                            ) : (
                              String(value)
                            )}
                          </td>
                        );
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        ) : null}
      </Container>
    </>
  );
}
