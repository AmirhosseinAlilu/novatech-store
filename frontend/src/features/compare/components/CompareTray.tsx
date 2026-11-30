import { Link } from 'react-router';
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
 * already on the compare page itself. The thumbnails come from the compare
 * query so the tray shows real images rather than placeholders; the "Compare"
 * button is enabled only at two or more so a one-product table is never
 * offered.
 */
export function CompareTray() {
  const items = useCompareStore((s) => s.items);
  const remove = useCompareStore((s) => s.remove);
  const clear = useCompareStore((s) => s.clear);
  const { data } = useCompareMatrix();

  if (items.length === 0) {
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

        <div className="flex min-w-0 flex-1 gap-2 overflow-x-auto">
          {items.map((item) => {
            const product = products.find((p) => p.id === item.productId);
            return (
              <div key={item.productId} className="relative size-12 shrink-0 overflow-hidden rounded-md bg-neutral-100">
                {product?.image && (
                  <SmartImage src={product.image.url} alt="" aspectRatio="1/1" className="size-full" />
                )}
                <button
                  type="button"
                  onClick={() => remove(item.productId)}
                  aria-label={`Remove product ${item.productId}`}
                  className="absolute -top-1 -end-1 size-5 rounded-full bg-neutral-800 p-0.5 text-white"
                >
                  <X className="size-4" aria-hidden="true" />
                </button>
              </div>
            );
          })}
        </div>

        <div className="flex shrink-0 gap-2">
          <button
            type="button"
            onClick={() => clear()}
            className="text-xs text-neutral-500 underline"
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
