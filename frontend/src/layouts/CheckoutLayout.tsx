import { Outlet } from 'react-router';
import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { useCheckoutStore, CHECKOUT_STEPS } from '@/stores/checkoutStore';
import { cn } from '@/lib/cn';
import { Check } from 'lucide-react';

const STEP_LABELS: Record<string, string> = {
  address: 'Address',
  shipping: 'Shipping',
  review: 'Review & Pay',
};

/**
 * The checkout's shell — a step indicator plus the page outlet.
 *
 * The step tracker is display-only: navigation goes through the store's
 * step or the back button, never by clicking a step directly. That is
 * deliberate — the shipping step is meaningless until an address exists,
 * and the review step is meaningless until a shipping method is picked.
 */
export function CheckoutLayout() {
  const step = useCheckoutStore((s) => s.step);

  const currentIndex = CHECKOUT_STEPS.indexOf(step);

  return (
    <>
      <Seo title="Checkout" noindex />
      <Container size="lg" className="py-8">
        <h1 className="mb-6 text-2xl font-bold">Checkout</h1>

        <nav aria-label="Checkout steps" className="mb-8">
          <ol className="flex items-center gap-2">
            {CHECKOUT_STEPS.map((key, i) => {
              const done = i < currentIndex;
              const active = i === currentIndex;
              return (
                <li key={key} className="flex items-center gap-2">
                  <span
                    aria-current={active ? 'step' : undefined}
                    className={cn(
                      'flex size-7 items-center justify-center rounded-full text-xs font-medium',
                      done && 'bg-brand-600 text-white',
                      active && 'bg-brand-100 text-brand-700 ring-2 ring-brand-500',
                      !done && !active && 'bg-neutral-100 text-neutral-500',
                    )}
                  >
                    {done ? <Check className="size-4" aria-hidden="true" /> : i + 1}
                  </span>
                  <span
                    className={cn(
                      'text-sm',
                      active ? 'font-medium text-neutral-900' : 'text-neutral-500',
                    )}
                  >
                    {STEP_LABELS[key]}
                  </span>
                  {i < CHECKOUT_STEPS.length - 1 && (
                    <span className="mx-2 h-px w-8 bg-neutral-200" aria-hidden="true" />
                  )}
                </li>
              );
            })}
          </ol>
        </nav>

        <Outlet />
      </Container>
    </>
  );
}
