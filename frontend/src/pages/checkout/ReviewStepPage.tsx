import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { useCheckoutSummary, useInitiatePayment, usePlaceOrder } from '@/features/checkout/queries';
import { useCheckoutStore } from '@/stores/checkoutStore';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Input } from '@/components/ui/Input';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Price } from '@/components/common/Price';
import { SmartImage } from '@/components/common/SmartImage';
import { toastStore } from '@/stores/toastStore';
import { redirectToGateway } from '@/features/checkout/redirectToGateway';
import { formatPrice } from '@/lib/formatters';
import { ApiError } from '@/lib/http';
import { ArrowLeft, Check, Ticket, Truck, X } from 'lucide-react';
import type { CheckoutErrorCode } from '@/features/checkout/types';

const COUPON_ERROR_MESSAGES: Record<string, string> = {
  coupon_not_found: 'Promo code not found.',
  coupon_inactive: 'This promo code is not active.',
  coupon_not_started: 'This promo code is not active yet.',
  coupon_expired: 'This promo code has expired.',
  coupon_min_order_not_met: 'Your order does not meet the minimum amount for this promo code.',
  coupon_usage_limit_reached: 'This promo code has reached its usage limit.',
  coupon_user_limit_reached: 'You have already used this promo code.',
  coupon_not_applicable: 'This promo code cannot be applied to the items in your cart.',
};

/**
 * The review step — the last look before the order is real.
 *
 * The customer sees the server's own numbers: the priced lines, the coupon
 * and shipping applied, the grand total they will actually pay. The
 * `expected_total` the order POST carries is exactly this number — if the
 * server's recompute disagrees, the customer is told the total moved, not
 * silently charged a different one.
 */
export default function ReviewStepPage() {
  const navigate = useNavigate();
  const { data, isPending, isError, refetch } = useCheckoutSummary();
  const addressId = useCheckoutStore((s) => s.addressId);
  const shippingMethodCode = useCheckoutStore((s) => s.shippingMethodCode);
  const couponCode = useCheckoutStore((s) => s.couponCode);
  const setCouponCode = useCheckoutStore((s) => s.setCouponCode);
  const note = useCheckoutStore((s) => s.note);
  const setNote = useCheckoutStore((s) => s.setNote);
  const idempotencyKey = useCheckoutStore((s) => s.idempotencyKey);
  const setStep = useCheckoutStore((s) => s.setStep);

  const placeOrder = usePlaceOrder();
  const initiatePayment = useInitiatePayment();
  const [couponInput, setCouponInput] = useState('');
  const [totalsChangedOpen, setTotalsChangedOpen] = useState(false);
  const isOrderPlaced = useRef(false);

  const summary = data?.data;
  const lines = useMemo(() => summary?.lines ?? [], [summary]);

  // A review step without its two prerequisites means the checkout was
  // entered mid-flow — send the customer back to where the answer lives.
  useEffect(() => {
    if (isOrderPlaced.current) return;
    if (!addressId) {
      setStep('address');
      navigate('/checkout', { replace: true });
    } else if (!shippingMethodCode) {
      setStep('shipping');
      navigate('/checkout/shipping', { replace: true });
    }
  }, [addressId, shippingMethodCode, setStep, navigate]);

  useEffect(() => {
    setCouponInput(couponCode ?? '');
  }, [couponCode]);

  const applyCoupon = () => {
    const code = couponInput.trim();
    if (!code) return;
    setCouponCode(code);
  };

  const removeCoupon = () => {
    setCouponCode(null);
    setCouponInput('');
  };

  const submitOrder = () => {
    if (!summary || !addressId || !shippingMethodCode) return;

    isOrderPlaced.current = true;

    placeOrder.mutate(
      {
        address_id: addressId,
        shipping_method_code: shippingMethodCode,
        coupon_code: couponCode,
        note: note || null,
        expected_total: summary.grand_total,
        idempotencyKey,
      },
      {
        onSuccess: (order) => {
          const number = order.success ? order.data.number : null;
          if (!number) {
            toastStore.getState().error('Invalid server response.');
            return;
          }
          // Hand the customer to the gateway right after the order exists —
          // one click from "confirm" to "pay at the bank".
          initiatePayment.mutate(
            { number },
            {
              onSuccess: (result) => {
                if (result.success && result.data.redirect) {
                  redirectToGateway(result.data.redirect);
                }
              },
              onError: () => {
                navigate(`/checkout/result/${number}?payment=awaiting`, { replace: true });
              },
            },
          );
        },
        onError: (error) => {
          isOrderPlaced.current = false;
          if (error instanceof ApiError && error.status === 409) {
            setTotalsChangedOpen(true);
            return;
          }
          if (error instanceof ApiError && error.status === 422) {
            const first = error.firstFieldError;
            const code = (first ?? '') as CheckoutErrorCode;
            if (code === 'totals_changed') {
              setTotalsChangedOpen(true);
              return;
            }
            toastStore.getState().error(COUPON_ERROR_MESSAGES[code] ?? first ?? 'Submitted details are invalid.');
            return;
          }
          toastStore.getState().error(error instanceof ApiError ? error.apiMessage : 'Failed to place order.');
        },
      },
    );
  };

  if (isError) {
    return <ErrorState title="Unable to load order summary" onRetry={() => refetch()} />;
  }

  const couponError = summary?.coupon_error;
  const couponErrorMessage = couponError ? COUPON_ERROR_MESSAGES[couponError] ?? 'Invalid promo code.' : null;

  return (
    <div className="flex flex-col gap-6 pb-28 lg:pb-0">
      {/* The lines */}
      <Card className="p-4">
        <h2 className="mb-4 font-medium">Order Items</h2>
        {isPending ? (
          <div className="flex flex-col gap-3">
            {Array.from({ length: 2 }).map((_, i) => (
              <Skeleton key={i} className="h-20 w-full rounded-lg" />
            ))}
          </div>
        ) : (
          <ul className="flex flex-col divide-y divide-neutral-100">
            {lines.map((line) => (
              <li key={line.variant_id} className="flex items-center gap-4 py-3">
                {line.product?.image && (
                  <SmartImage
                    src={line.product.image.url}
                    alt={line.product.image.alt ?? ''}
                    className="size-16 shrink-0 rounded-md object-cover"
                  />
                )}
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium">{line.product?.name ?? '—'}</p>
                  <p className="text-xs text-neutral-500">
                    {line.variant.attributes.map((a) => a.value).join(', ')}
                  </p>
                  <p className="text-xs text-neutral-500">Qty: {line.quantity}</p>
                </div>
                <div className="shrink-0 text-sm">
                  <Price price={line.line_total ?? null} />
                </div>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {/* Coupon */}
      <Card className="p-4">
        <h2 className="mb-3 flex items-center gap-2 font-medium">
          <Ticket className="size-4" aria-hidden="true" />
          Promo Code
        </h2>
        {couponCode && summary?.coupon_discount_total ? (
          <div className="flex items-center justify-between rounded-md bg-success-50 px-3 py-2">
            <div className="flex items-center gap-2">
              <Check className="size-4 text-success-600" aria-hidden="true" />
              <span className="text-sm font-medium text-success-700">{couponCode}</span>
              <span className="text-xs text-success-600">−{formatPrice(summary.coupon_discount_total)}</span>
            </div>
            <button
              type="button"
              onClick={removeCoupon}
              className="rounded p-1 text-neutral-400 hover:bg-neutral-100 hover:text-neutral-600"
              aria-label="Remove promo code"
            >
              <X className="size-4" aria-hidden="true" />
            </button>
          </div>
        ) : (
          <div className="flex gap-2">
            <Input
              value={couponInput}
              onChange={(e) => setCouponInput(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  applyCoupon();
                }
              }}
              placeholder="Enter promo code"
              className="flex-1"
              dir="ltr"
            />
            <Button variant="secondary" onClick={applyCoupon} disabled={!couponInput.trim()}>
              Apply
            </Button>
          </div>
        )}
        {couponErrorMessage && (
          <p className="mt-2 text-sm text-danger-600" role="alert">
            {couponErrorMessage}
          </p>
        )}
      </Card>

      {/* Note */}
      <Card className="p-4">
        <h2 className="mb-3 font-medium">Order Note (Optional)</h2>
        <textarea
          value={note}
          onChange={(e) => setNote(e.target.value)}
          rows={2}
          maxLength={500}
          placeholder="Delivery or order instructions…"
          className="w-full rounded-md border border-neutral-300 px-3 py-2 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
        />
      </Card>

      {/* The numbers — what the server says this order costs. */}
      <Card className="p-4">
        <h2 className="mb-4 font-medium">Cost Summary</h2>
        <dl className="flex flex-col gap-2 text-sm">
          <div className="flex justify-between">
            <dt className="text-neutral-600">Subtotal</dt>
            <dd><Price price={summary?.subtotal ?? null} /></dd>
          </div>
          {summary?.product_discount_total ? (
            <div className="flex justify-between text-success-700">
              <dt>Item Discounts</dt>
              <dd>−<Price price={summary.product_discount_total ?? null} /></dd>
            </div>
          ) : null}
          {summary?.coupon_discount_total ? (
            <div className="flex justify-between text-success-700">
              <dt>Promo Discount</dt>
              <dd>−<Price price={summary.coupon_discount_total ?? null} /></dd>
            </div>
          ) : null}
          <div className="flex justify-between">
            <dt className="text-neutral-600">
              <span className="inline-flex items-center gap-1">
                <Truck className="size-4" aria-hidden="true" />
                Shipping
              </span>
            </dt>
            <dd>{summary?.shipping_total === 0 ? 'Free' : <Price price={summary?.shipping_total ?? null} />}</dd>
          </div>
          {summary?.tax_total ? (
            <div className="flex justify-between">
              <dt className="text-neutral-600">Tax</dt>
              <dd><Price price={summary.tax_total ?? null} /></dd>
            </div>
          ) : null}
          <div className="mt-2 flex justify-between border-t border-neutral-200 pt-3 text-base font-bold">
            <dt>Total Due</dt>
            <dd><Price price={summary?.grand_total ?? null} /></dd>
          </div>
        </dl>
      </Card>

      {/* The sticky pay bar — always in reach. */}
      <div className="fixed inset-x-0 bottom-0 z-10 border-t border-neutral-200 bg-white p-4 lg:static lg:border-0 lg:bg-transparent lg:p-0">
        <div className="mx-auto flex max-w-3xl items-center justify-between gap-4">
          <div>
            <p className="text-xs text-neutral-500">Total Due</p>
            <div className="text-lg font-bold"><Price price={summary?.grand_total ?? null} /></div>
          </div>
          <Button
            size="lg"
            loading={placeOrder.isPending || initiatePayment.isPending}
            disabled={!summary || summary.has_blocking_issues || isPending}
            onClick={submitOrder}
            className="min-w-40"
          >
            {placeOrder.isPending ? 'Placing order…' : initiatePayment.isPending ? 'Connecting to gateway…' : 'Pay Now'}
          </Button>
        </div>
      </div>

      <div className="flex justify-start">
        <Button variant="ghost" onClick={() => { setStep('shipping'); navigate('/checkout/shipping'); }}>
          <ArrowLeft className="size-4" aria-hidden="true" />
          Back to Shipping
        </Button>
      </div>

      {/* The "the numbers moved" dialog — the one case where the server
           says the basket the customer reviewed is not the basket it
           priced. */}
      <Dialog open={totalsChangedOpen} onClose={() => setTotalsChangedOpen(false)} title="Order Total Changed">
        <p className="text-sm text-neutral-600">
          Prices or availability of one or more items have changed since you viewed this page.
          Please review the updated summary.
        </p>
        <div className="mt-4 flex justify-end">
          <Button
            onClick={() => {
              setTotalsChangedOpen(false);
              refetch();
            }}
          >
            Review Again
          </Button>
        </div>
      </Dialog>
    </div>
  );
}
