import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useCurrentUser } from '@/features/auth/queries';
import { useGuestCartStore } from '@/stores/guestCartStore';
import { cartApi } from './api';
import { toastStore } from '@/stores/toastStore';
import { cartKeys } from './queries';

/**
 * The merge-on-login hook — the seam between guest and authenticated carts.
 *
 * The hook watches the current-user query and, the moment a guest cart
 * exists and the user is signed in, calls `/cart/merge` once and clears
 * the local store on success. The server is idempotent so a second tab
 * merging the same guest lines produces the same answer — the in-flight
 * guard is what stops the same app instance from firing it twice, not a
 * lock the backend has to honour.
 *
 * On failure the guest cart is left alone; the next app load retries,
 * because a customer who just logged in should not lose their basket to a
 * dropped request.
 */
export function useCartMergeOnAuth() {
  const { data: user } = useCurrentUser();
  const lines = useGuestCartStore((s) => s.lines);
  const clear = useGuestCartStore((s) => s.clear);
  const queryClient = useQueryClient();
  const inFlight = useRef(false);

  useEffect(() => {
    // Nothing to merge: no signed-in user or an empty guest cart.
    if (!user || lines.length === 0 || inFlight.current) {
      return;
    }

    inFlight.current = true;

    cartApi
      .merge(lines.map((l) => ({ variant_id: l.variantId, quantity: l.quantity })))
      .then(() => {
        clear();
        queryClient.invalidateQueries({ queryKey: cartKeys.all });
        toastStore.getState().success('Your cart has been synced');
      })
      .catch(() => {
        // The merge failed — keep the guest cart so the customer does not
        // lose their basket to a dropped request.
        toastStore.getState().error('Failed to sync your cart. Please try again.');
      })
      .finally(() => {
        inFlight.current = false;
      });
  }, [user, lines, clear, queryClient]);
}
