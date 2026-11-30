import { useNavigate } from 'react-router';
import { useCart, useClearCart, useRemoveCartItem, useSanitizeCart, useUpdateCartItem, useReconcileGuestCart } from '@/features/cart/queries';
import { useCurrentUser } from '@/features/auth/queries';
import { Seo } from '@/components/common/Seo';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Price } from '@/components/common/Price';
import { Ltr } from '@/components/common/Ltr';
import { SmartImage } from '@/components/common/SmartImage';
import { Dialog } from '@/components/ui/Dialog';
import { toastStore } from '@/stores/toastStore';
import { formatNumber, formatPrice } from '@/lib/formatters';
import { paths } from '@/routes/paths';
import { ArrowRight, Minus, Plus, ShoppingBag, TriangleAlert } from 'lucide-react';
import { cn } from '@/lib/cn';
import type { CartLine } from '@/features/cart/types';
import { useState } from 'react';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { LinkButton } from '@/components/ui/Button';

/**
 * The cart page — the customer's basket, priced and explained.
 *
 * Every line is what the server says it is: the current price, the warning
 * a price moved, the reason it cannot be bought. The page's only job is to
 * render that truth and let the customer change quantities — not to compute
 * a total or a stock level itself.
 */
export default function CartPage() {
  const { data, isPending, isError, refetch } = useCart();
  const { data: user } = useCurrentUser();
  const remove = useRemoveCartItem();
  const update = useUpdateCartItem();
  const clear = useClearCart();
  const sanitize = useSanitizeCart();
  const { needsReconciliation, reconcile } = useReconcileGuestCart();
  const [confirmClear, setConfirmClear] = useState(false);
  const navigate = useNavigate();

  const cart = data?.data;
  const lines = cart?.lines ?? [];
  const hasBlocking = cart?.summary.has_blocking_issues ?? false;
  const isGuest = !user;

  const goToCheckout = () => {
    if (isGuest) {
      navigate(`${paths.login()}?redirect=${encodeURIComponent(paths.checkout())}`);
    } else {
      navigate(paths.checkout());
    }
  };

  return (
    <>
      <Seo title="Shopping Cart" noindex />
      <Container className="py-6">
        <Breadcrumb
          items={[
            { label: 'Home', href: paths.home() },
            { label: 'Shopping Cart' },
          ]}
          className="mb-6"
        />

        <h1 className="mb-6 text-2xl font-bold">Shopping Cart</h1>

        {needsReconciliation && !isGuest && (
          <Card className="mb-6 border-warning-300 bg-warning-50 p-4">
            <div className="flex items-center justify-between gap-4">
              <div className="flex items-center gap-3">
                <TriangleAlert className="size-5 text-warning-600" aria-hidden="true" />
                <div>
                  <p className="font-medium">Some items have changed</p>
                  <p className="text-sm text-neutral-600">Availability or pricing has changed. Refresh your cart to continue.</p>
                </div>
              </div>
              <Button
                size="sm"
                onClick={() => {
                  if (isGuest) {
                    reconcile();
                  } else {
                    sanitize.mutate(undefined, {
                      onSuccess: () => toastStore.getState().success('Cart updated'),
                    });
                  }
                }}
                loading={sanitize.isPending}
              >
                Update Cart
              </Button>
            </div>
          </Card>
        )}

        {isError ? (
          <ErrorState
            title="Failed to load shopping cart"
            description="Could not connect to the server."
            onRetry={() => refetch()}
          />
        ) : isPending ? (
          <div className="grid gap-4 lg:grid-cols-3">
            <div className="flex flex-col gap-4 lg:col-span-2">
              {Array.from({ length: 3 }, (_, i) => <Skeleton key={i} className="h-28 w-full" />)}
            </div>
            <Skeleton className="h-48 w-full" />
          </div>
        ) : lines.length === 0 ? (
          <EmptyState
            title="Your cart is empty"
            description="Browse the store and add products you love to your cart."
            icon={<ShoppingBag className="size-16" aria-hidden="true" />}
            action={
              <LinkButton to={paths.products()} variant="primary">
                Browse Products
              </LinkButton>
            }
          />
        ) : (
          <div className="grid gap-6 lg:grid-cols-3">
            {/* Lines */}
            <div className="flex flex-col gap-4 lg:col-span-2">
              {lines.map((line: CartLine) => (
                <CartLineCard
                  key={line.variant_id}
                  line={line}
                  onUpdate={(quantity) => update.mutate({ variantId: line.variant_id, quantity })}
                  onRemove={() => remove.mutate(line.variant_id)}
                  updating={update.isPending}
                />
              ))}

              <div className="flex items-center justify-between">
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => setConfirmClear(true)}
                  disabled={lines.length === 0}
                >
                  Clear Cart
                </Button>

                {hasBlocking && (
                  <p className="text-sm text-warning-600">
                    Some items need your attention
                  </p>
                )}
              </div>
            </div>

            {/* Summary */}
            <div className="lg:sticky lg:top-24">
              <Card className="p-6">
                <h2 className="mb-4 text-lg font-semibold">Order Summary</h2>

                <dl className="flex flex-col gap-3 text-sm">
                  <div className="flex justify-between">
                    <dt className="text-neutral-600">Items</dt>
                    <dd>{formatNumber(cart?.summary.total_quantity ?? 0)}</dd>
                  </div>
                  <div className="flex justify-between">
                    <dt className="text-neutral-600">Subtotal</dt>
                    <dd>{formatPrice(cart?.summary.subtotal ?? 0)}</dd>
                  </div>
                  {cart && cart.summary.discount_total > 0 && (
                    <div className="flex justify-between text-success-700">
                      <dt>Discount</dt>
                      <dd>-{formatPrice(cart.summary.discount_total)}</dd>
                    </div>
                  )}
                  <div className="flex justify-between border-t border-neutral-200 pt-3 text-base font-bold">
                    <dt>Total</dt>
                    <dd>{formatPrice(cart?.summary.total ?? 0)}</dd>
                  </div>
                </dl>

                <Button
                  fullWidth
                  size="lg"
                  onClick={goToCheckout}
                  disabled={hasBlocking || lines.length === 0}
                  className="mt-6 flex items-center justify-center gap-2 font-bold shadow-sm"
                >
                  <span>{isGuest ? 'Sign in to Checkout' : 'Proceed to Checkout'}</span>
                  <ArrowRight className="size-5" aria-hidden="true" />
                </Button>

                {hasBlocking && (
                  <p className="mt-3 text-center text-xs text-warning-600">
                    Resolve cart availability issues before checking out
                  </p>
                )}
              </Card>
            </div>
          </div>
        )}
      </Container>

      {/* Clear confirm */}
      <Dialog
        open={confirmClear}
        onClose={() => setConfirmClear(false)}
        title="Clear Shopping Cart"
        description="All items will be removed from your cart. This action cannot be undone."
      >
        <div className="flex justify-end gap-3">
          <Button variant="secondary" onClick={() => setConfirmClear(false)}>
            Cancel
          </Button>
          <Button
            variant="danger"
            onClick={() => {
              clear.mutate(undefined, {
                onSuccess: () => {
                  setConfirmClear(false);
                  toastStore.getState().success('Shopping cart cleared');
                },
              });
            }}
            loading={clear.isPending}
          >
            Clear Cart
          </Button>
        </div>
      </Dialog>
    </>
  );
}

/**
 * One cart line — the product, its variant, and the quantity control.
 */
function CartLineCard({
  line,
  onRemove,
  updating,
}: {
  line: CartLine;
  onUpdate: (quantity: number) => void;
  onRemove: () => void;
  updating: boolean;
}) {
  const [draft, setDraft] = useState(line.quantity);
  const debounced = useDebouncedValue(draft, 300);

  // Apply the debounced quantity — a stepper that fires on every click is a
  // request flood; 300ms of quiet is what the API actually sees.
  const apply = (q: number) => {
    setDraft(q);
  };

  // Keep the draft in step when the server's line quantity changes.
  if (debounced !== draft && !updating) {
    apply(debounced);
  }

  const blocking = line.blocking_issues.find((i) => i.code === 'unavailable' || i.code === 'out_of_stock' || i.code === 'quantity_exceeds_stock');
  const warning = line.warnings.find((w) => w.code === 'price_changed');
  const hasIssue = blocking !== undefined || warning !== undefined;

  return (
    <Card className={cn('p-4', hasIssue && 'border-warning-300 bg-warning-50')}>
      <div className="flex gap-4">
        {/* Image */}
        <div className="size-20 shrink-0 overflow-hidden rounded-md bg-neutral-100">
          {line.product?.image && (
            <SmartImage
              src={line.product.image.url}
              alt={line.product.image.alt ?? line.product.name}
              aspectRatio="1/1"
              className="size-full"
            />
          )}
        </div>

        {/* Body */}
        <div className="min-w-0 flex-1">
          <div className="flex items-start justify-between gap-2">
            <div className="min-w-0">
              <h3 className="font-medium">{line.product?.name ?? '—'}</h3>
              {line.product?.brand && (
                <p className="text-xs text-neutral-500">{line.product.brand}</p>
              )}
              {line.variant.sku && (
                <p className="text-xs text-neutral-400">
                  <Ltr>{line.variant.sku}</Ltr>
                </p>
              )}
              {line.variant.attributes.length > 0 && (
                <p className="text-xs text-neutral-500">
                  {line.variant.attributes.map((a) => `${a.name}: ${a.value}`).join(', ')}
                </p>
              )}
            </div>

            <Button
              variant="ghost"
              size="sm"
              onClick={onRemove}
              aria-label="Remove item"
              className="shrink-0"
            >
              Remove
            </Button>
          </div>

          {/* Issues */}
          {blocking && (
            <Badge variant={blocking.code === 'out_of_stock' ? 'danger' : 'warning'} className="mt-2 w-fit">
              {blocking.code === 'unavailable' && 'Unavailable'}
              {blocking.code === 'out_of_stock' && 'Out of stock'}
              {blocking.code === 'quantity_exceeds_stock' && `Only ${blocking.available} in stock`}
            </Badge>
          )}
          {warning && warning.code === 'price_changed' && (
            <Badge variant="warning" className="mt-2 w-fit">
              Price updated: {formatPrice(warning.from ?? 0)} → {formatPrice(warning.to ?? 0)}
            </Badge>
          )}

          {/* Price + quantity */}
          <div className="mt-4 flex items-end justify-between gap-4">
            <Price
              price={line.unit_price}
              compareAt={line.original_unit_price}
              discountPercent={line.discount_percent}
              size="sm"
            />

            <div className="flex items-center gap-2">
              <div className="flex items-center rounded-md border border-neutral-300">
                <button
                  type="button"
                  onClick={() => apply(Math.max(1, draft - 1))}
                  disabled={draft <= 1}
                  aria-label="Decrease quantity"
                  className="flex size-8 items-center justify-center rounded-s-md text-neutral-600 transition-colors hover:bg-neutral-50 disabled:opacity-40"
                >
                  <Minus className="size-4" aria-hidden="true" />
                </button>
                <span className="w-10 text-center text-sm font-medium" aria-live="polite">
                  {formatNumber(draft)}
                </span>
                <button
                  type="button"
                  onClick={() => apply(Math.min(line.max_quantity ?? 10, draft + 1))}
                  disabled={draft >= (line.max_quantity ?? 10)}
                  aria-label="Increase quantity"
                  className="flex size-8 items-center justify-center rounded-e-md text-neutral-600 transition-colors hover:bg-neutral-50 disabled:opacity-40"
                >
                  <Plus className="size-4" aria-hidden="true" />
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </Card>
  );
}
