import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { useOrder, useInitiatePayment, useCancelOrder } from '@/features/checkout/queries';
import { cartKeys } from '@/features/cart/queries';
import { useGuestCartStore } from '@/stores/guestCartStore';
import { useCheckoutStore } from '@/stores/checkoutStore';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Price } from '@/components/common/Price';
import { Seo } from '@/components/common/Seo';
import { redirectToGateway } from '@/features/checkout/redirectToGateway';
import { toastStore } from '@/stores/toastStore';
import { paths } from '@/routes/paths';
import { CheckCircle2, Clock, XCircle } from 'lucide-react';

/**
 * Where the gateway sends the customer back.
 *
 * The URL carries `?payment=success|failed|cancelled` from the callback's
 * redirect; the page's own read of the order is the truth — the query
 * string is only a hint for which face to show while the fetch resolves.
 */
export default function OrderResultPage() {
  const { orderNumber } = useParams<{ orderNumber: string }>();
  const [searchParams] = useSearchParams();
  const paymentHint = searchParams.get('payment');
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { data, isPending, isError, refetch } = useOrder(orderNumber);
  const initiatePayment = useInitiatePayment();
  const cancelOrder = useCancelOrder();
  const [remaining, setRemaining] = useState<number | null>(null);
  const liveRef = useRef<HTMLParagraphElement>(null);

  const order = data?.data;

  // Ensure Header cart count, guest cart, and orders list reflect settled payment immediately.
  useEffect(() => {
    if (order?.status === 'paid' || paymentHint === 'success') {
      useCheckoutStore.getState().reset();
      useGuestCartStore.getState().clear();
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    }
  }, [order?.status, paymentHint, queryClient]);

  // Poll every 5s while the order is still awaiting payment — the bank's
  // callback may land after the redirect has already brought the customer
  // here.
  useEffect(() => {
    if (!order || order.status !== 'awaiting_payment') return;
    const id = window.setInterval(() => refetch(), 5000);
    return () => window.clearInterval(id);
  }, [order, refetch]);

  // The countdown — expires_at is the order's own deadline, so the timer
  // is the server saying how long the customer actually has, not a guess.
  useEffect(() => {
    if (!order?.expires_at || order.status !== 'awaiting_payment') {
      setRemaining(null);
      return;
    }
    const deadline = new Date(order.expires_at).getTime();
    const tick = () => {
      const left = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
      setRemaining(left);
      if (liveRef.current) {
        liveRef.current.textContent = `Time remaining to complete payment: ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
      }
    };
    tick();
    const id = window.setInterval(tick, 1000);
    return () => window.clearInterval(id);
  }, [order?.expires_at, order?.status]);

  const pay = () => {
    if (!order) return;
    initiatePayment.mutate(
      { number: order.number },
      {
        onSuccess: (result) => {
          if (result.success && result.data.redirect) {
            redirectToGateway(result.data.redirect);
          }
        },
        onError: () => toastStore.getState().error('Unable to connect to the payment gateway.'),
      },
    );
  };

  const cancel = () => {
    if (!order) return;
    cancelOrder.mutate(order.number, {
      onSuccess: () => {
        toastStore.getState().success('Order cancelled.');
        refetch();
      },
      onError: () => toastStore.getState().error('Unable to cancel order.'),
    });
  };

  if (isError) {
    return (
      <Container className="py-12">
        <ErrorState title="Order not found" onRetry={() => refetch()} />
      </Container>
    );
  }

  const status = order?.status;
  const isPaid = status === 'paid';
  const isAwaiting = status === 'awaiting_payment';
  const failed = status === 'cancelled' || paymentHint === 'failed' || paymentHint === 'cancelled';

  return (
    <>
      <Seo title={`Order ${orderNumber}`} noindex />
      <Container size="lg" className="py-10">
        <div className="mx-auto max-w-2xl">
          <Card className="p-6 text-center">
            {isPending ? (
              <Skeleton className="mx-auto h-40 w-full" />
            ) : isPaid ? (
              <>
                <CheckCircle2 className="mx-auto size-14 text-success-600" aria-hidden="true" />
                <h1 className="mt-4 text-xl font-bold text-success-700">Payment Successful</h1>
                <p className="mt-2 text-sm text-neutral-600">Your order has been placed and is now being processed.</p>
                <p className="mt-1 text-sm text-neutral-500">Order number: <span className="font-mono font-medium">{order?.number}</span></p>
                <div className="mt-6 flex justify-center gap-3">
                  <Button onClick={() => navigate(paths.home())}>Continue Shopping</Button>
                  {order && (
                    <Button variant="secondary" onClick={() => navigate(paths.orderDetail(order.number))}>
                      View Order
                    </Button>
                  )}
                </div>
              </>
            ) : isAwaiting ? (
              <>
                <Clock className="mx-auto size-14 text-warning-600" aria-hidden="true" />
                <h1 className="mt-4 text-xl font-bold">Awaiting Payment</h1>
                <p className="mt-2 text-sm text-neutral-600">Your order has been created, but payment has not been completed yet.</p>
                <p className="mt-1 text-sm text-neutral-500">Order number: <span className="font-mono font-medium">{order?.number}</span></p>
                {remaining !== null && remaining > 0 && (
                  <p ref={liveRef} aria-live="polite" className="mt-3 text-sm font-medium text-warning-700">
                    Time remaining to pay: {Math.floor(remaining / 60)}:{String(remaining % 60).padStart(2, '0')}
                  </p>
                )}
                {remaining === 0 && (
                  <p className="mt-3 text-sm text-danger-600">The payment window has expired.</p>
                )}
                <div className="mt-6 flex justify-center gap-3">
                  <Button onClick={pay} loading={initiatePayment.isPending}>
                    Retry Payment
                  </Button>
                  <Button variant="ghost" onClick={cancel} loading={cancelOrder.isPending}>
                    Cancel Order
                  </Button>
                </div>
              </>
            ) : (
              <>
                <XCircle className="mx-auto size-14 text-danger-600" aria-hidden="true" />
                <h1 className="mt-4 text-xl font-bold text-danger-700">
                  {failed ? 'Payment Failed' : 'Order Cancelled'}
                </h1>
                <p className="mt-2 text-sm text-neutral-600">
                  {failed
                    ? 'Your payment could not be completed. You can retry payment or cancel the order.'
                    : 'This order has been cancelled.'}
                </p>
                {order && <p className="mt-1 text-sm text-neutral-500">Order number: <span className="font-mono font-medium">{order?.number}</span></p>}
                {failed && order?.status === 'awaiting_payment' && (
                  <div className="mt-6 flex justify-center gap-3">
                    <Button onClick={pay} loading={initiatePayment.isPending}>
                      Retry Payment
                    </Button>
                    <Button variant="ghost" onClick={cancel}>
                      Cancel Order
                    </Button>
                  </div>
                )}
                <div className="mt-6">
                  <Link to={paths.home()} className="text-sm text-brand-600 hover:underline">
                    Back to Store
                  </Link>
                </div>
              </>
            )}
          </Card>

          {/* Order detail */}
          {order && (
            <Card className="mt-6 p-6">
              <h2 className="mb-4 font-medium">Order Details</h2>
              <dl className="flex flex-col gap-2 text-sm">
                <div className="flex justify-between">
                  <dt className="text-neutral-600">Status</dt>
                  <dd className="font-medium">
                    {isPaid ? 'Paid' : isAwaiting ? 'Awaiting payment' : order.status === 'cancelled' ? 'Cancelled' : order.status}
                  </dd>
                </div>
                <div className="flex justify-between">
                  <dt className="text-neutral-600">Order Number</dt>
                  <dd className="font-mono">{order.number}</dd>
                </div>
                {order.items && order.items.length > 0 && (
                  <div className="mt-2">
                    <dt className="mb-2 text-neutral-600">Items</dt>
                    <dd>
                      <ul className="flex flex-col gap-1.5">
                        {order.items.map((item) => (
                          <li key={item.id} className="flex justify-between gap-4">
                            <span className="text-neutral-700">
                              {item.product_name} × {item.quantity}
                            </span>
                            <Price price={item.line_total ?? null} />
                          </li>
                        ))}
                      </ul>
                    </dd>
                  </div>
                )}
                <div className="mt-2 flex justify-between border-t border-neutral-200 pt-3 font-bold">
                  <dt>Total</dt>
                  <dd><Price price={order.grand_total ?? null} /></dd>
                </div>
              </dl>
            </Card>
          )}
        </div>
      </Container>
    </>
  );
}
