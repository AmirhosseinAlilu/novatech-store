import { Link, useLocation } from 'react-router';
import { useCompareStore } from '@/stores/compareStore';
import { paths } from '@/routes/paths';
import { formatNumber } from '@/lib/formatters';
import { X } from 'lucide-react';
import { SmartImage } from '@/components/common/SmartImage';
import { useCompareMatrix } from '@/features/compare/queries';

/**
 * The compare tray — the floating bar that says "compare these".
 *
 * Shown when the customer has picked at least one product and is not
 * already on the compare page itself. The thumbnails use stored card previews
 * immediately (even for the first picked item) and enrich from the compare
 * query once loaded; the "Compare" link enables at two or more items.
 */
export function CompareTray() {
  const { pathname } = useLocation();
  const items = useCompareStore((s) => s.items);
  const previews = useCompareStore((s) => s.previews);
  const remove = useCompareStore((s) => s.remove);
  const clear = useCompareStore((s) => s.clear);
  const { data } = useCompareMatrix();

  if (items.length === 0 || pathname === paths.compare()) {
    return null;
  }

  const products = data?.data?.products ?? [];

  return (
    <div
      role="region"
      aria-label="Compare products"
      className="fixed bottom-16 start-0 end-0 z-sticky mx-auto max-w-3xl px-4 md:bottom-6"
    >
      <div className="flex items-center gap-4 rounded-xl border border-neutral-200 bg-white p-3 shadow-xl">
        <p className="shrink-0 text-sm font-medium">
          Compare ({formatNumber(items.length)})
        </p>

        <div className="flex min-w-0 flex-1 gap-3 overflow-x-auto py-1">
          {items.map((item) => {
            const product = products.find((p) => p.id === item.productId);
            const preview = previews[item.productId];
            const imageUrl = product?.image?.url ?? preview?.imageUrl ?? '/placeholder.jpg';
            const title = product?.name ?? preview?.name ?? `Product ${item.productId}`;
            return (
              <div key={item.productId} className="relative size-12 shrink-0" title={title}>
                <div className="size-full overflow-hidden rounded-md border border-neutral-200/80 bg-neutral-100">
                  <SmartImage src={imageUrl} alt={title} aspectRatio="1/1" className="size-full" />
                </div>
                <button
                  type="button"
                  onClick={() => remove(item.productId)}
                  aria-label={`Remove ${title}`}
                  className="absolute -top-1.5 -end-1.5 flex size-5 items-center justify-center rounded-full bg-neutral-800 text-white shadow-xs transition-colors hover:bg-neutral-900 cursor-pointer"
                >
                  <X className="size-3.5" aria-hidden="true" />
                </button>
              </div>
            );
          })}
        </div>

        <div className="flex shrink-0 items-center gap-3">
          <button
            type="button"
            onClick={() => clear()}
            className="text-xs text-neutral-500 underline transition-colors hover:text-neutral-800 cursor-pointer"
          >
            Clear
          </button>
          <Link
            to={paths.compare()}
            aria-disabled={items.length < 2}
            className={`rounded-md px-4 py-2 text-sm font-medium ${
              items.length >= 2
                ? 'bg-brand-600 text-white transition-colors hover:bg-brand-700'
                : 'pointer-events-none bg-neutral-200 text-neutral-400'
            }`}
          >
            Compare
          </Link>
        </div>
      </div>
    </div>
  );
}
