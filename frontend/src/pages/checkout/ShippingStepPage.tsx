import { useNavigate } from 'react-router';
import { useCheckoutSummary } from '@/features/checkout/queries';
import { useCheckoutStore } from '@/stores/checkoutStore';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { formatPrice } from '@/lib/formatters';
import { Truck } from 'lucide-react';
import { useEffect } from 'react';
import { toastStore } from '@/stores/toastStore';

/**
 * The checkout's shipping step — pick how the order gets to the address.
 *
 * Every option is what the server's summary computed: the cost for this
 * basket and this province, and whether the method serves the province at
 * all. An unavailable method is rendered but disabled rather than hidden,
 * because a customer whose province is not served should see that, not
 * wonder where the option went.
 */
export default function ShippingStepPage() {
  const navigate = useNavigate();
  const { data, isPending, isError, refetch } = useCheckoutSummary();
  const shippingMethodCode = useCheckoutStore((s) => s.shippingMethodCode);
  const setShippingMethod = useCheckoutStore((s) => s.setShippingMethod);
  const setStep = useCheckoutStore((s) => s.setStep);
  const addressId = useCheckoutStore((s) => s.addressId);

  // A shipping step with no address means the checkout was entered
  // mid-flow — send the customer back to the step that produces one.
  useEffect(() => {
    if (!addressId) {
      setStep('address');
      navigate('/checkout', { replace: true });
    }
  }, [addressId, setStep, navigate]);

  const summary = data?.data;
  const options = summary?.shipping_options ?? [];

  useEffect(() => {
    if (!shippingMethodCode && options.length > 0) {
      const firstAvailable = options.find((o) => o.available);
      if (firstAvailable) {
        setShippingMethod(firstAvailable.code);
      }
    }
  }, [shippingMethodCode, options, setShippingMethod]);

  const continueToReview = () => {
    if (!shippingMethodCode) {
      toastStore.getState().error('Please select a shipping method first.');
      return;
    }
    setStep('review');
    navigate('/checkout/review');
  };

  if (isError) {
    return <ErrorState title="Unable to load checkout summary" onRetry={() => refetch()} />;
  }

  return (
    <div className="flex flex-col gap-4">
      {isPending ? (
        <div className="flex flex-col gap-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-20 w-full rounded-lg" />
          ))}
        </div>
      ) : options.length === 0 ? (
        <p className="text-sm text-neutral-600">No shipping methods are available for this address.</p>
      ) : (
        <div className="flex flex-col gap-3" role="radiogroup" aria-label="Select shipping method">
          {options.map((option) => {
            const selected = shippingMethodCode === option.code;
            return (
              <Card
                key={option.code}
                role="radio"
                aria-checked={selected}
                aria-disabled={!option.available}
                tabIndex={option.available ? 0 : -1}
                onClick={() => option.available && setShippingMethod(option.code)}
                onKeyDown={(e) => {
                  if ((e.key === 'Enter' || e.key === ' ') && option.available) {
                    e.preventDefault();
                    setShippingMethod(option.code);
                  }
                }}
                className={
                  'border-2 p-4 transition-colors ' +
                  (option.available
                    ? 'cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 ' +
                      (selected ? 'border-brand-500 bg-brand-50' : 'border-neutral-200 hover:border-neutral-300')
                    : 'cursor-not-allowed border-neutral-200 bg-neutral-50 opacity-60')
                }
              >
                <div className="flex items-center justify-between gap-4">
                  <div className="flex items-center gap-3">
                    <Truck className="size-5 shrink-0 text-neutral-400" aria-hidden="true" />
                    <div>
                      <p className="font-medium">{option.name}</p>
                      {option.description && (
                        <p className="mt-0.5 text-xs text-neutral-500">{option.description}</p>
                      )}
                      {(option.estimated_days_min !== null || option.estimated_days_max !== null) && (
                        <p className="mt-0.5 text-xs text-neutral-500">
                          {option.estimated_days_min === option.estimated_days_max
                            ? `Est. ${option.estimated_days_min} business days`
                            : `Est. ${option.estimated_days_min}–${option.estimated_days_max} business days`}
                        </p>
                      )}
                      {!option.available && (
                        <p className="mt-0.5 text-xs text-neutral-500">Unavailable for the selected state</p>
                      )}
                    </div>
                  </div>
                  <p className="shrink-0 font-medium">
                    {option.cost === null ? '—' : option.cost === 0 ? 'Free' : formatPrice(option.cost)}
                  </p>
                </div>
              </Card>
            );
          })}
        </div>
      )}

      <div className="mt-4 flex justify-between">
        <Button variant="ghost" onClick={() => { setStep('address'); navigate('/checkout'); }}>
          Back to Address
        </Button>
        <Button onClick={continueToReview} disabled={!shippingMethodCode}>
          Continue to Review
        </Button>
      </div>
    </div>
  );
}
