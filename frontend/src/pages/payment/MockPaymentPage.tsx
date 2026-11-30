import { useEffect, useState } from 'react';
import { useParams } from 'react-router';
import { checkoutApi } from '@/features/checkout/api';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Price } from '@/components/common/Price';
import { Seo } from '@/components/common/Seo';
import { Ban, CheckCircle2, CreditCard, Lock, ShieldCheck, XCircle } from 'lucide-react';
import type { MockPaymentInfo } from '@/features/checkout/types';

/**
 * Simulated Card Checkout — portfolio-grade interactive payment gateway page.
 *
 * Rendered only in local development, E2E test builds, or when `VITE_DEMO_MODE`
 * / `VITE_ENABLE_MOCK_PAYMENT` is explicitly `'true'`. Allows visitors and
 * automated tests to simulate approved, declined, or cancelled card outcomes
 * against the backend mock callback endpoint.
 */
export default function MockPaymentPage() {
  const { authority } = useParams<{ authority: string }>();
  const [info, setInfo] = useState<MockPaymentInfo | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(false);

  useEffect(() => {
    if (!authority) {
      setError(true);
      setLoading(false);
      return;
    }
    checkoutApi
      .mockPayment(authority)
      .then((res) => {
        if (res.success && res.data) {
          setInfo(res.data);
        } else {
          setError(true);
        }
      })
      .catch(() => setError(true))
      .finally(() => setLoading(false));
  }, [authority]);

  const decide = (status: 'success' | 'failed' | 'cancelled') => {
    if (!info) return;
    const url = new URL(`${window.location.origin}/api/v1/payments/mock/callback`);
    url.searchParams.set('ref', info.reference);
    url.searchParams.set('status', status);
    url.searchParams.set('amount', String(info.amount));
    url.searchParams.set('authority', authority ?? '');
    window.location.assign(url.toString());
  };

  return (
    <>
      <Seo title="Simulated Card Checkout" noindex />
      <Container size="sm" className="py-12">
        <Card className="mx-auto max-w-md overflow-hidden border border-neutral-200 p-8 shadow-md">
          <div className="flex flex-col items-center text-center">
            <div className="inline-flex items-center gap-1.5 rounded-full bg-warning-100 px-3 py-1 text-xs font-medium text-warning-800">
              <ShieldCheck className="size-3.5" aria-hidden="true" />
              Test Mode — Simulated Gateway
            </div>
            <h1 className="mt-4 text-xl font-bold text-neutral-900">Simulated Card Checkout</h1>
            <p className="mt-1 text-xs text-neutral-500">
              No real card is charged. Select a payment outcome to return to NovaTech Store.
            </p>
          </div>

          {loading ? (
            <Skeleton className="mx-auto mt-6 h-32 w-full" />
          ) : error || !info ? (
            <div className="mt-6">
              <ErrorState title="Payment session not found" />
            </div>
          ) : (
            <>
              <div className="mt-6 rounded-xl border border-neutral-200 bg-neutral-50 p-4">
                <div className="flex items-center justify-between text-xs text-neutral-600">
                  <span>Order Reference</span>
                  <span className="font-mono font-semibold text-neutral-900">{info.order_number}</span>
                </div>
                <div className="mt-3 flex items-center justify-between border-t border-neutral-200 pt-3">
                  <span className="text-sm font-medium text-neutral-700">Total Due (USD)</span>
                  <Price price={info.amount ?? null} size="xl" />
                </div>
              </div>

              <div className="mt-4 rounded-xl border border-brand-200/70 bg-brand-50/40 p-4">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2 text-sm font-medium text-neutral-900">
                    <CreditCard className="size-4 text-brand-600" aria-hidden="true" />
                    <span>Visa Test Card •••• 4242</span>
                  </div>
                  <span className="text-xs font-mono text-neutral-500">12/28 · CVC 424</span>
                </div>
                <div className="mt-2 flex items-center gap-1.5 text-[11px] text-neutral-500">
                  <Lock className="size-3" aria-hidden="true" />
                  <span>Encrypted sandbox callback token: {info.reference.slice(0, 12)}…</span>
                </div>
              </div>

              <div className="mt-6 flex flex-col gap-3">
                <Button onClick={() => decide('success')}>
                  <CheckCircle2 className="size-4" aria-hidden="true" />
                  Authorize Payment (Success)
                </Button>
                <Button variant="secondary" onClick={() => decide('failed')}>
                  <XCircle className="size-4" aria-hidden="true" />
                  Simulate Declined Card
                </Button>
                <Button variant="ghost" onClick={() => decide('cancelled')}>
                  <Ban className="size-4" aria-hidden="true" />
                  Cancel & Return to Store
                </Button>
              </div>
            </>
          )}
        </Card>
      </Container>
    </>
  );
}
