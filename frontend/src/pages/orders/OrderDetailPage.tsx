import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { useOrderDetail } from '@/features/orders/queries';
import { useInitiatePayment, useCancelOrder } from '@/features/checkout/queries';
import { statusPresentation, PROGRESS_STEPS } from '@/features/orders/status';
import { redirectToGateway } from '@/features/checkout/redirectToGateway';
import { Seo } from '@/components/common/Seo';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Price } from '@/components/common/Price';
import { Ltr } from '@/components/common/Ltr';
import { SmartImage } from '@/components/common/SmartImage';
import { toastStore } from '@/stores/toastStore';
import { formatDate, formatDateTime, formatPrice } from '@/lib/formatters';
import { paths } from '@/routes/paths';
import { cn } from '@/lib/cn';
import { ApiError } from '@/lib/http';
import {
  Check,
  Copy,
  CreditCard,
  FileText,
  Package,
  RotateCcw,
  Star,
  XCircle,
} from 'lucide-react';
import type { OrderDetail } from '@/features/orders/types';

/**
 * The order statuses a review may be written for — mirrors
 * `shop.reviews.eligible_order_statuses` on the backend, which is the
 * authority; this constant only decides whether the "Write a review" link
 * renders at all.
 */
const REVIEWABLE_ORDER_STATUSES = ['paid', 'processing', 'packed', 'shipped', 'delivered'];

/**
 * The order detail — the full story of one order.
 *
 * The timeline walks the order's own history rows, whitelisted by the
 * backend's presenter; the payment block shows the latest attempt, not the
 * internal audit trail.
 */
export default function OrderDetailPage() {
  const { orderNumber } = useParams<{ orderNumber: string }>();
  const navigate = useNavigate();
  const { data, isPending, isError, refetch } = useOrderDetail(orderNumber);
  const initiatePayment = useInitiatePayment();
  const cancelOrder = useCancelOrder();
  const [cancelOpen, setCancelOpen] = useState(false);
  const [secondsLeft, setSecondsLeft] = useState<number | null>(null);
  const announceRef = useRef<HTMLSpanElement>(null);

  const order = data?.order;
  const serverTime = data?.serverTime;

  const serverOffset = useMemo(() => {
    if (!serverTime || !order?.expires_at) return 0;
    return new Date(serverTime).getTime() - Date.now();
  }, [serverTime, order?.expires_at]);

  // Countdown to expires_at — corrected by the server's own clock so the
  // customer's skewed device doesn't show a wrong timer.
  useEffect(() => {
    if (!order?.expires_at || order.status !== 'awaiting_payment') {
      setSecondsLeft(null);
      return;
    }
    const deadline = new Date(order.expires_at).getTime() + serverOffset;
    const tick = () => {
      const left = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
      setSecondsLeft(left);
      if (announceRef.current) {
        const minutes = Math.floor(left / 60);
        announceRef.current.textContent =
          left <= 0 ? 'Payment window expired' : `${minutes} minute${minutes === 1 ? '' : 's'} remaining to pay`;
      }
    };
    tick();
    const id = window.setInterval(tick, 1000);
    return () => window.clearInterval(id);
  }, [order?.expires_at, order?.status, serverOffset]);

  // Refetch once when the countdown hits zero — the order's status flips to
  // expired and the timeline should show it.
  const expiredOnce = useRef(false);
  useEffect(() => {
    if (secondsLeft === 0 && !expiredOnce.current) {
      expiredOnce.current = true;
      refetch();
    }
  }, [secondsLeft, refetch]);

  if (isError) {
    const err = isError as unknown as ApiError;
    if (err?.status === 404) {
      navigate('/404', { replace: true });
      return null;
    }
    return (
      <Container className="py-12">
        <ErrorState title="Order not found" onRetry={() => refetch()} />
      </Container>
    );
  }

  if (isPending || !order) {
    return (
      <Container className="py-8">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="mt-4 h-32 w-full" />
        <Skeleton className="mt-4 h-48 w-full" />
      </Container>
    );
  }

  const pres = statusPresentation(order.status);
  const StatusIcon = pres.icon;

  const copy = async (text: string, label: string) => {
    try {
      await navigator.clipboard.writeText(text);
      toastStore.getState().success(`${label} copied`);
    } catch {
      toastStore.getState().error('Failed to copy');
    }
  };

  const pay = () => {
    initiatePayment.mutate(
      { number: order.number },
      {
        onSuccess: (result) => {
          if (result.success && result.data?.redirect) {
            redirectToGateway(result.data.redirect);
          }
        },
        onError: () => toastStore.getState().error('Unable to connect to the payment gateway.'),
      },
    );
  };

  const cancel = () => {
    cancelOrder.mutate(order.number, {
      onSuccess: () => {
        setCancelOpen(false);
        toastStore.getState().success('Order cancelled.');
        refetch();
      },
      onError: () => toastStore.getState().error('Unable to cancel order.'),
    });
  };


  return (
    <>
      <Seo title={`Order ${order.number}`} noindex />
      <Container size="lg" className="py-8">
        <Breadcrumb
          items={[
            { label: 'Home', href: paths.home() },
            { label: 'My Orders', href: '/orders' },
            { label: `Order ${order.number}` },
          ]}
          className="mb-6"
        />

        {/* Header */}
        <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
          <div>
            <div className="flex items-center gap-3">
              <h1 className="text-xl font-bold">
                Order <Ltr className="font-mono">{order.number}</Ltr>
              </h1>
              <button
                type="button"
                onClick={() => copy(order.number, 'Order number')}
                className="rounded p-1.5 text-neutral-500 hover:bg-neutral-100 hover:text-neutral-700"
                aria-label="Copy order number"
              >
                <Copy className="size-4" aria-hidden="true" />
              </button>
            </div>
            <p className="mt-1 flex items-center gap-2 text-sm text-neutral-600">
              <time dateTime={order.placed_at ?? undefined}>{formatDate(order.placed_at)}</time>
              <span
                className={cn('inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium', pres.badge)}
              >
                <StatusIcon className="size-4" aria-hidden="true" />
                {pres.label}
              </span>
            </p>
          </div>

          <div className="flex gap-2">
            {order.invoice_available && (
              <Button variant="secondary" onClick={() => navigate(`/orders/${order.number}/invoice`)}>
                <FileText className="size-4" aria-hidden="true" />
                View Invoice
              </Button>
            )}
            {order.can_request_return && (
              <Button variant="secondary" onClick={() => navigate(paths.orderReturn(order.number))}>
                <RotateCcw className="size-4" aria-hidden="true" />
                Request Return
              </Button>
            )}
            {order.can_pay && (
              <Button onClick={pay} loading={initiatePayment.isPending}>
                <CreditCard className="size-4" aria-hidden="true" />
                Pay Now
              </Button>
            )}
            {order.can_cancel && (
              <Button variant="ghost" onClick={() => setCancelOpen(true)}>
                <XCircle className="size-4" aria-hidden="true" />
                Cancel Order
              </Button>
            )}
          </div>
        </div>

        {/* Refund & Returns Banners */}
        {order.refund_state && order.refund_state !== 'none' && (
          <Card className="mb-6 border-purple-200 bg-purple-50/70 p-4">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
              <div className="flex items-center gap-2">
                <RotateCcw className="size-4 text-purple-600" aria-hidden="true" />
                <span className="font-bold text-purple-900">
                  {order.refund_state === 'full' ? 'Full refund issued:' : 'Partial refund issued:'}
                </span>
                <span className="text-purple-800 font-medium">
                  {formatPrice(order.refunded_total ?? 0)} has been refunded to the customer&apos;s account.
                </span>
              </div>
              <span className="text-purple-700">
                Net order total: {formatPrice(order.net_total ?? order.grand_total)}
              </span>
            </div>
          </Card>
        )}

        {order.returns && order.returns.length > 0 && (
          <Card className="mb-6 border-sky-200 bg-sky-50/70 p-4">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
              <div className="flex items-center gap-2 text-sky-900">
                <Package className="size-4 text-sky-600" aria-hidden="true" />
                <span>
                  <strong>{order.returns.length}</strong> return {order.returns.length === 1 ? 'request has' : 'requests have'} been submitted for this order.
                </span>
              </div>
              <div className="flex flex-wrap gap-2">
                {order.returns.map((r) => (
                  <Link
                    key={r.id}
                    to={paths.accountReturnDetail(r.number)}
                    className="inline-flex items-center gap-1 rounded-lg border border-sky-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-sky-800 hover:bg-sky-100"
                  >
                    Return {r.number} ({r.status_label})
                  </Link>
                ))}
              </div>
            </div>
          </Card>
        )}

        {/* Pay countdown */}
        {secondsLeft !== null && secondsLeft > 0 && (
          <Card className="mb-6 border-warning-300 bg-warning-50 p-4">
            <p className="flex items-center gap-2 text-sm font-medium text-warning-800">
              <CreditCard className="size-4" aria-hidden="true" />
              Payment window:
              <Ltr className="font-mono">
                {Math.floor(secondsLeft / 60)}:{String(secondsLeft % 60).padStart(2, '0')}
              </Ltr>
              <span ref={announceRef} aria-live="polite" className="sr-only">
                Time remaining for payment
              </span>
            </p>
          </Card>
        )}

        {/* Timeline */}
        <Card className="mb-6 p-4">
          <h2 className="mb-4 font-medium">Order Status</h2>
          <OrderTimeline order={order} />
        </Card>

        <div className="grid gap-6 lg:grid-cols-3">
          {/* Items */}
          <div className="lg:col-span-2">
            <Card className="p-4">
              <h2 className="mb-4 font-medium">Order Items</h2>
              <ul className="flex flex-col divide-y divide-neutral-100">
                {order.items.map((item) => (
                  <li key={item.id} className="flex items-center gap-4 py-4">
                    {item.image_url ? (
                      <SmartImage
                        src={item.image_url}
                        alt={item.product_name}
                        className="size-16 shrink-0 rounded-md object-cover"
                      />
                    ) : (
                      <span className="flex size-16 shrink-0 items-center justify-center rounded-md bg-neutral-100">
                        <Package className="size-6 text-neutral-400" aria-hidden="true" />
                      </span>
                    )}
                    <div className="min-w-0 flex-1">
                      {item.product_slug ? (
                        <Link
                          to={paths.product(item.product_slug)}
                          className="text-sm font-medium text-brand-700 hover:underline"
                        >
                          {item.product_name}
                        </Link>
                      ) : (
                        <p className="text-sm font-medium">{item.product_name}</p>
                      )}
                      <p className="mt-0.5 text-xs text-neutral-500">
                        {item.variant_label}
                        {item.attributes?.length ? ` — ${item.attributes.map((a) => a.value).join(', ')}` : ''}
                      </p>
                      <p className="mt-0.5 flex items-center gap-2 text-xs text-neutral-500">
                        <Ltr>{item.sku}</Ltr> · Qty: {item.quantity}
                        {item.product_slug && REVIEWABLE_ORDER_STATUSES.includes(order.status) && (
                          <>
                            {' · '}
                            <Link
                              to={`${paths.product(item.product_slug)}#reviews`}
                              className="inline-flex items-center gap-1 font-medium text-brand-600 hover:underline"
                            >
                              <Star className="size-3" aria-hidden="true" />
                              Write a review
                            </Link>
                          </>
                        )}
                      </p>
                    </div>
                    <div className="shrink-0 text-end text-sm">
                      {item.original_unit_price > item.unit_price && (
                        <p className="text-xs text-neutral-400 line-through">
                          {formatPrice(item.original_unit_price)}
                        </p>
                      )}
                      <Price price={item.line_total} />
                    </div>
                  </li>
                ))}
              </ul>
            </Card>
          </div>

          {/* Side column */}
          <div className="flex flex-col gap-4">
            {/* Totals */}
            <Card className="p-4">
              <h2 className="mb-4 font-medium">Payment Summary</h2>
              <dl className="flex flex-col gap-2 text-sm">
                <div className="flex justify-between">
                  <dt className="text-neutral-600">Subtotal</dt>
                  <dd><Price price={order.subtotal} /></dd>
                </div>
                {order.product_discount_total > 0 && (
                  <div className="flex justify-between text-success-700">
                    <dt>Item Discounts</dt>
                    <dd>−<Price price={order.product_discount_total} /></dd>
                  </div>
                )}
                {order.coupon_discount_total > 0 && (
                  <div className="flex justify-between text-success-700">
                    <dt>Promo Code{order.coupon_code ? ` (${order.coupon_code})` : ''}</dt>
                    <dd>−<Price price={order.coupon_discount_total} /></dd>
                  </div>
                )}
                <div className="flex justify-between">
                  <dt className="text-neutral-600">Shipping</dt>
                  <dd>{order.shipping_total === 0 ? 'Free' : <Price price={order.shipping_total} />}</dd>
                </div>
                {order.tax_total > 0 && (
                  <div className="flex justify-between">
                    <dt className="text-neutral-600">Tax</dt>
                    <dd><Price price={order.tax_total} /></dd>
                  </div>
                )}
                <div className="mt-2 flex justify-between border-t border-neutral-200 pt-3 font-bold">
                  <dt>Grand Total</dt>
                  <dd><Price price={order.grand_total} /></dd>
                </div>
              </dl>
            </Card>

            {/* Address */}
            <Card className="p-4">
              <h2 className="mb-3 font-medium">Shipping Address</h2>
              <p className="text-sm font-medium">{order.address.recipient_name}</p>
              <p className="mt-1 text-sm text-neutral-600">
                {order.address.address_line}
                {order.address.plaque ? `, #${order.address.plaque}` : ''}
                {order.address.unit ? `, Unit ${order.address.unit}` : ''}
                {`, ${order.address.city}, ${order.address.province}`}
              </p>
              <p className="mt-1 text-xs text-neutral-500">
                <Ltr>{order.address.recipient_phone}</Ltr> · ZIP <Ltr>{order.address.postal_code}</Ltr>
              </p>
            </Card>

            {/* Shipping method */}
            {order.shipping.method_name && (
              <Card className="p-4">
                <h2 className="mb-3 font-medium">Shipping Method</h2>
                <p className="text-sm">{order.shipping.method_name}</p>
              </Card>
            )}

            {/* Shipment */}
            {order.shipment && (
              <Card className="p-4">
                <h2 className="mb-3 font-medium">Shipment Tracking</h2>
                {order.shipment.carrier && <p className="text-sm">{order.shipment.carrier}</p>}
                {order.shipment.tracking_code && (
                  <div className="mt-1 flex items-center gap-2">
                    <Ltr className="font-mono text-sm">{order.shipment.tracking_code}</Ltr>
                    <button
                      type="button"
                      onClick={() => copy(order.shipment!.tracking_code!, 'Tracking code')}
                      className="rounded p-1 text-neutral-500 hover:bg-neutral-100"
                      aria-label="Copy tracking code"
                    >
                      <Copy className="size-3.5" aria-hidden="true" />
                    </button>
                  </div>
                )}
              </Card>
            )}

            {/* Note */}
            {order.customer_note && (
              <Card className="p-4">
                <h2 className="mb-3 font-medium">Order Note</h2>
                <p className="text-sm text-neutral-600">{order.customer_note}</p>
              </Card>
            )}
          </div>
        </div>

        {/* Cancel confirm */}
        <Dialog open={cancelOpen} onClose={() => setCancelOpen(false)} title="Cancel Order">
          <p className="text-sm text-neutral-600">
            Are you sure you want to cancel this order? Item stock will be returned to the store.
          </p>
          <div className="mt-4 flex justify-end gap-3">
            <Button variant="ghost" onClick={() => setCancelOpen(false)}>Keep Order</Button>
            <Button variant="danger" loading={cancelOrder.isPending} onClick={cancel}>
              Cancel Order
            </Button>
          </div>
        </Dialog>
      </Container>
    </>
  );
}

function buildTimeline(order: OrderDetail) {
  const reached = new Set(order.timeline.map((t) => t.code));
  const cancelled = order.timeline.find((t) => t.code === 'cancelled');
  const refunded = order.timeline.find((t) => t.code === 'refunded');

  const steps = PROGRESS_STEPS.map((step) => ({
    ...step,
    reached: reached.has(step.code) || (step.code === 'placed'),
    reachedAt: order.timeline.find((t) => t.code === step.code)?.reached_at ?? null,
  }));

  return { steps, cancelled, refunded };
}

/**
 * The status timeline — the order's own history rendered as steps.
 */
function OrderTimeline({ order }: { order: OrderDetail }) {
  const { steps, cancelled, refunded } = buildTimeline(order);

  return (
    <ol className="flex flex-col gap-4 sm:flex-row sm:items-start" aria-label="Order timeline">
      {steps.map((step, i) => {
        const isCurrent = !step.reached && i > 0 && (steps[i - 1]?.reached ?? false);
        return (
          <li key={step.code} className="flex flex-1 items-start gap-3 sm:flex-col sm:items-center sm:text-center">
            <span
              aria-current={isCurrent ? 'step' : undefined}
              className={cn(
                'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                step.reached ? 'bg-success-600 text-white' : isCurrent ? 'bg-brand-100 text-brand-700 ring-2 ring-brand-500' : 'bg-neutral-200 text-neutral-500',
              )}
            >
              {step.reached ? <Check className="size-4" aria-hidden="true" /> : i + 1}
            </span>
            <div className="min-w-0">
              <p className={cn('text-sm', step.reached ? 'font-medium' : 'text-neutral-500')}>
                {step.label}
              </p>
              {step.reachedAt && (
                <p className="mt-0.5 text-xs text-neutral-500">
                  {formatDateTime(step.reachedAt)}
                </p>
              )}
            </div>
          </li>
        );
      })}
      {(cancelled || refunded) && (
        <li className="flex flex-1 items-start gap-3 sm:flex-col sm:items-center sm:text-center">
          <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-danger-600 text-white">
            <XCircle className="size-4" aria-hidden="true" />
          </span>
          <div className="min-w-0">
            <p className="text-sm font-medium text-danger-700">
              {refunded ? 'Refunded' : 'Cancelled'}
            </p>
            {cancelled?.reason && (
              <p className="mt-0.5 text-xs text-neutral-500">
                {cancelled.reason === 'expired' ? 'Payment window expired' : cancelled.reason === 'user_cancelled' ? 'Cancelled by customer' : cancelled.reason}
              </p>
            )}
          </div>
        </li>
      )}
    </ol>
  );
}
