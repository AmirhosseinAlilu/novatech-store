import { useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { useOrders } from '@/features/orders/queries';
import { useOrderFilters } from '@/features/orders/useOrderFilters';
import { statusPresentation } from '@/features/orders/status';
import { Seo } from '@/components/common/Seo';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Pagination } from '@/components/common/Pagination';
import { Price } from '@/components/common/Price';
import { Ltr } from '@/components/common/Ltr';
import { SmartImage } from '@/components/common/SmartImage';
import { formatDate, formatNumber } from '@/lib/formatters';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { paths } from '@/routes/paths';
import { Package, Search } from 'lucide-react';
import { cn } from '@/lib/cn';
import type { OrderListItem } from '@/features/orders/types';

const GROUPS = [
  { key: 'all', label: 'All' },
  { key: 'open', label: 'Open' },
  { key: 'processing', label: 'Processing' },
  { key: 'shipped', label: 'Shipped' },
  { key: 'delivered', label: 'Delivered' },
  { key: 'cancelled', label: 'Cancelled' },
  { key: 'refunded', label: 'Refunded' },
] as const;

/**
 * The orders list — the customer's order history.
 *
 * Filter state is the URL; the tabs, the search box and the pagination all
 * read and write it, so a refresh or a shared link reproduces the same
 * view.
 */
export default function OrdersPage() {
  const { filters, setFilter } = useOrderFilters();
  const [searchInput, setSearchInput] = useState(filters.q);
  const debouncedQ = useDebouncedValue(searchInput, 400);
  const navigate = useNavigate();

  const params = useMemo(
    () => ({ status: filters.status, q: debouncedQ, page: filters.page }),
    [filters.status, filters.page, debouncedQ],
  );

  const { data, isPending, isError, refetch, isFetching } = useOrders(params);

  const orders = data?.items ?? [];
  const counts = data?.meta.counts ?? {};
  const meta = data?.meta;

  const hasFilter = filters.status !== 'all' || debouncedQ !== '';

  return (
    <>
      <Seo title="My Orders" noindex />
      <Container size="lg" className="py-8">
        <h1 className="mb-6 text-2xl font-bold">My Orders</h1>

        {/* Search */}
        <div className="mb-4">
          <div className="relative max-w-md">
            <Search className="absolute end-3 top-1/2 size-4 -translate-y-1/2 text-neutral-400" aria-hidden="true" />
            <input
              type="search"
              value={searchInput}
              onChange={(e) => setSearchInput(e.target.value)}
              placeholder="Search order number…"
              className="w-full rounded-md border border-neutral-300 bg-white py-2 ps-3 pe-9 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
              aria-label="Search order number"
            />
          </div>
        </div>

        {/* Status tabs */}
        <div role="tablist" aria-label="Filter order status" className="mb-6 flex flex-wrap gap-2" aria-busy={isFetching}>
          {GROUPS.map((group) => {
            const active = filters.status === group.key;
            const count = counts[group.key] ?? 0;
            return (
              <button
                key={group.key}
                role="tab"
                aria-selected={active}
                onClick={() => setFilter({ status: group.key })}
                className={cn(
                  'rounded-full px-4 py-1.5 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500',
                  active
                    ? 'bg-brand-600 text-white'
                    : 'bg-neutral-100 text-neutral-700 hover:bg-neutral-200',
                )}
              >
                {group.label}
                {count > 0 && (
                  <span className={cn('ms-1.5', active ? 'text-white/80' : 'text-neutral-500')}>
                    ({formatNumber(count)})
                  </span>
                )}
              </button>
            );
          })}
        </div>

        {/* The list */}
        {isPending ? (
          <div className="flex flex-col gap-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-28 w-full rounded-lg" />
            ))}
          </div>
        ) : isError ? (
          <ErrorState title="Unable to load orders" onRetry={() => refetch()} />
        ) : orders.length === 0 ? (
          hasFilter ? (
            <EmptyState
              icon={<Package className="size-10" />}
              title="No matching orders found"
              description="Try changing your filter or search query."
              action={
                <Button variant="secondary" onClick={() => { setFilter({ status: 'all' }); setSearchInput(''); }}>
                  Clear Filters
                </Button>
              }
            />
          ) : (
            <EmptyState
              icon={<Package className="size-10" />}
              title="No orders yet"
              description="Place your first order from our catalog."
              action={<Button onClick={() => navigate(paths.products())}>Browse Products</Button>}
            />
          )
        ) : (
          <>
            <p aria-live="polite" className="mb-4 text-sm text-neutral-600">
              {formatNumber(meta?.total ?? 0)} {meta?.total === 1 ? 'order' : 'orders'}
            </p>
            <ul className="flex flex-col gap-3">
              {orders.map((order) => (
                <OrderCard key={order.number} order={order} />
              ))}
            </ul>

            {meta && meta.last_page > 1 && (
              <div className="mt-6">
                <Pagination currentPage={meta.current_page} lastPage={meta.last_page} />
              </div>
            )}
          </>
        )}
      </Container>
    </>
  );
}

/**
 * One order in the list — the card the customer scans to pick an order.
 */
function OrderCard({ order }: { order: OrderListItem }) {
  const pres = statusPresentation(order.status);
  const StatusIcon = pres.icon;
  const preview = order.items_preview ?? [];

  return (
    <li>
      <Link
        to={`/orders/${order.number}`}
        className="block rounded-lg transition-shadow focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
      >
        <Card className="p-4 transition-shadow hover:shadow-md">
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0 flex-1">
              <div className="flex items-center gap-3">
                <Ltr className="font-mono text-sm font-medium">{order.number}</Ltr>
                <span
                  className={cn('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium', pres.badge)}
                >
                  <StatusIcon className="size-3.5" aria-hidden="true" />
                  {pres.label}
                </span>
              </div>

              <div className="mt-2 flex items-center gap-2 text-xs text-neutral-500">
                <time dateTime={order.placed_at ?? undefined}>{formatDate(order.placed_at)}</time>
                <span>·</span>
                <span>{formatNumber(order.items_count)} {order.items_count === 1 ? 'item' : 'items'}</span>
              </div>

              {preview.length > 0 && (
                <div className="mt-3 flex items-center gap-2">
                  {preview.map((item, i) => (
                    item.image_url ? (
                      <SmartImage
                        key={i}
                        src={item.image_url}
                        alt={item.name}
                        aspectRatio="1/1"
                        className="size-10 shrink-0 rounded-md border border-neutral-200/70"
                        imgClassName="object-cover"
                      />
                    ) : (
                      <span key={i} className="flex size-10 items-center justify-center rounded-md bg-neutral-100">
                        <Package className="size-4 text-neutral-400" aria-hidden="true" />
                      </span>
                    )
                  ))}
                  {order.items_count > 3 && (
                    <span className="text-xs text-neutral-500">+{formatNumber(order.items_count - 3)}</span>
                  )}
                </div>
              )}
            </div>

            <div className="flex shrink-0 flex-col items-end gap-2">
              <Price price={order.grand_total} size="lg" />
              {order.can_pay && (
                <span className="text-xs text-warning-700">
                  Awaiting payment
                </span>
              )}
            </div>
          </div>
        </Card>
      </Link>
    </li>
  );
}
