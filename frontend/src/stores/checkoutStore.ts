import { create } from 'zustand';
import { persist, createJSONStorage } from 'zustand/middleware';
import { z } from 'zod';

/**
 * The checkout's in-flight choices — a client-side concern, so it lives in
 * sessionStorage rather than the URL. A refresh mid-checkout should not
 * make the customer re-pick their address, and a new tab should not inherit
 * it — hence sessionStorage over localStorage.
 *
 * `idempotencyKey` is the whole reason this store exists: the one key is
 * minted once for a checkout session and reused across retries, so a
 * double-click or a dropped connection answers the same order instead of a
 * second one. It rotates only when the checkout completes or the customer
 * explicitly restarts.
 */
const schema = z.object({
  step: z.enum(['address', 'shipping', 'review']),
  addressId: z.number().int().positive().nullable(),
  shippingMethodCode: z.string().nullable(),
  couponCode: z.string().nullable(),
  note: z.string().max(500),
  idempotencyKey: z.string().min(1),
  lastSummaryTotal: z.number().int().min(0).nullable(),
});

export type CheckoutStep = z.infer<typeof schema>['step'];

interface CheckoutState {
  step: CheckoutStep;
  addressId: number | null;
  shippingMethodCode: string | null;
  couponCode: string | null;
  note: string;
  /**
   * The dedup token for this checkout attempt — minted once, reused on
   * retries, rotated by reset().
   */
  idempotencyKey: string;
  /**
   * The grand_total the last /checkout/summary answered — what the order's
   * expected_total should be.
   */
  lastSummaryTotal: number | null;

  setStep: (step: CheckoutStep) => void;
  setAddressId: (id: number | null) => void;
  setShippingMethod: (code: string | null) => void;
  setCouponCode: (code: string | null) => void;
  setNote: (note: string) => void;
  setLastSummaryTotal: (total: number | null) => void;
  reset: () => void;
}

const STEPS: CheckoutStep[] = ['address', 'shipping', 'review'];

function freshKey(): string {
  return crypto.randomUUID();
}

export const useCheckoutStore = create<CheckoutState>()(
  persist(
    (set) => ({
      step: 'address',
      addressId: null,
      shippingMethodCode: null,
      couponCode: null,
      note: '',
      idempotencyKey: freshKey(),
      lastSummaryTotal: null,

      setStep: (step) => set({ step }),
      setAddressId: (addressId) => set({ addressId }),
      setShippingMethod: (shippingMethodCode) => set({ shippingMethodCode }),
      setCouponCode: (couponCode) => set({ couponCode }),
      setNote: (note) => set({ note }),
      setLastSummaryTotal: (lastSummaryTotal) => set({ lastSummaryTotal }),
      reset: () =>
        set({
          step: 'address',
          addressId: null,
          shippingMethodCode: null,
          couponCode: null,
          note: '',
          idempotencyKey: freshKey(),
          lastSummaryTotal: null,
        }),
    }),
    {
      name: 'shop:checkout:v1',
      storage: createJSONStorage(() => sessionStorage),
      /**
       * Rehydrate defensively — a hand-edited or stale session blob should
       * fail closed back to the initial state, never crash the checkout.
       */
      merge: (persisted, current) => {
        const parsed = schema.safeParse(persisted);
        if (!parsed.success) {
          return current;
        }
        return { ...current, ...parsed.data };
      },
    },
  ),
);

export const CHECKOUT_STEPS = STEPS;
