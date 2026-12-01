import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCurrentUser } from '@/features/auth/queries';
import { cartApi } from './api';
import { useGuestCartStore } from '@/stores/guestCartStore';
import type { CartPayload, GuestCartLine } from './types';
import type { ApiResponse } from '@/types/api';

/**
 * The cart's query surface — the one hook components call for a cart.
 *
 * Two backends, one shape: an authenticated user reads GET /cart, a guest
 * quotes their localStorage lines through POST /cart/quote. Both return the
 * same `CartPayload` so a component does not care which produced it. The
 * query key carries the guest's own lines because the result is a function
 * of them — a quantity change in the store is a new query, not a stale one.
 */

export const cartKeys = {
  all: ['cart'] as const,
  show: () => [...cartKeys.all, 'show'] as const,
  guest: (lines: GuestCartLine[]) => [...cartKeys.all, 'guest', lines] as const,
};

/**
 * The cart — whichever backend the user is on.
 */
export function useCart() {
  const { data: user } = useCurrentUser();
  const guestLines = useGuestCartStore((s) => s.lines);

  const isAuthenticated = user !== null && user !== undefined;

  return useQuery({
    queryKey: isAuthenticated ? cartKeys.show() : cartKeys.guest(guestLines),
    queryFn: async (): Promise<ApiResponse<CartPayload>> => {
      if (isAuthenticated) {
        return cartApi.show();
      }
      const payload = await cartApi.quote(
        guestLines.map((l) => ({ variant_id: l.variantId, quantity: l.quantity })),
      );
      return { success: true, data: payload.data ?? emptyCart(), meta: payload.meta ?? {}, errors: [] };
    },
    enabled: isAuthenticated || guestLines.length > 0,
    placeholderData: (previous) => previous,
  });
}

function emptyCart(): CartPayload {
  return {
    lines: [],
    summary: {
      lines_count: 0,
      total_quantity: 0,
      subtotal: 0,
      discount_total: 0,
      total: 0,
      has_blocking_issues: false,
    },
  };
}

/**
 * Quantity of one specific variant currently in the cart.
 *
 * Uses a targeted TanStack Query `select` so changing one cart item does not
 * force every unrelated ProductCard in a listing grid to re-render.
 */
export function useCartItemQuantity(variantId: number | null): number {
  const { data: user } = useCurrentUser();
  const isAuthenticated = user !== null && user !== undefined;

  const guestQuantity = useGuestCartStore((s) =>
    variantId ? (s.lines.find((l) => l.variantId === variantId)?.quantity ?? 0) : 0,
  );

  const { data: authQuantity = 0 } = useQuery({
    queryKey: cartKeys.show(),
    queryFn: () => cartApi.show(),
    enabled: isAuthenticated && variantId !== null,
    select: (res) => {
      if (!variantId) return 0;
      const lines = (res.data as CartPayload | undefined)?.lines ?? [];
      return lines.find((l) => l.variant_id === variantId)?.quantity ?? 0;
    },
  });

  return isAuthenticated ? authQuantity : guestQuantity;
}

/**
 * How many items the cart's badge should show.
 *
 * For a guest this is the local store's count — instant, no round-trip.
 * For an authenticated user it comes from the cart query.
 */
export function useCartCount() {
  const { data: user } = useCurrentUser();
  const guestLines = useGuestCartStore((s) => s.lines);
  const { data } = useCart();

  if (!user) {
    return guestLines.reduce((n, l) => n + l.quantity, 0);
  }

  return (data?.data as CartPayload | undefined)?.summary.total_quantity ?? 0;
}

/**
 * Add a variant to the cart.
 */
export function useAddToCart() {
  const queryClient = useQueryClient();
  const { data: user } = useCurrentUser();
  const add = useGuestCartStore((s) => s.add);

  return useMutation({
    mutationFn: async ({ variantId, quantity }: { variantId: number; quantity: number }) => {
      if (user) {
        return cartApi.add(variantId, quantity);
      }
      add(variantId, quantity);
      return null;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
    },
  });
}

/**
 * Set a line's quantity.
 */
export function useUpdateCartItem() {
  const queryClient = useQueryClient();
  const { data: user } = useCurrentUser();
  const update = useGuestCartStore((s) => s.update);

  return useMutation({
    mutationFn: async ({ variantId, quantity }: { variantId: number; quantity: number }) => {
      if (user) {
        return cartApi.update(variantId, quantity);
      }
      update(variantId, quantity);
      return null;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
    },
  });
}

/**
 * Remove a line.
 */
export function useRemoveCartItem() {
  const queryClient = useQueryClient();
  const { data: user } = useCurrentUser();
  const remove = useGuestCartStore((s) => s.remove);

  return useMutation({
    mutationFn: async (variantId: number) => {
      if (user) {
        return cartApi.remove(variantId);
      }
      remove(variantId);
      return null;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
    },
  });
}

/**
 * Empty the cart.
 */
export function useClearCart() {
  const queryClient = useQueryClient();
  const { data: user } = useCurrentUser();
  const clear = useGuestCartStore((s) => s.clear);

  return useMutation({
    mutationFn: async () => {
      if (user) {
        return cartApi.clear();
      }
      clear();
      return null;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
    },
  });
}

/**
 * Fix stale cart lines.
 */
export function useSanitizeCart() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: cartApi.sanitize,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
    },
  });
}

/**
 * Fold the guest cart into the server's on login.
 */
export function useMergeCart() {
  const queryClient = useQueryClient();
  const clear = useGuestCartStore((s) => s.clear);

  return useMutation({
    mutationFn: (items: Array<{ variant_id: number; quantity: number }>) => cartApi.merge(items),
    onSuccess: () => {
      clear();
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
    },
  });
}

/**
 * Fix up the guest cart from a quote — prune what cannot be bought.
 */
export function useReconcileGuestCart() {
  const lines = useGuestCartStore((s) => s.lines);
  const { data } = useCart();

  return {
    needsReconciliation:
      data !== undefined && data.data !== null && lines.length > 0
        ? (data.data as CartPayload).lines.length < lines.length ||
          (data.data as CartPayload).lines.some((l) => l.blocking_issues.length > 0)
        : false,
    reconcile: () => {
      if (data?.data) {
        const payload = data.data as CartPayload;
        const next = reconcileGuestCart(lines, payload);
        useGuestCartStore.setState({ lines: next });
      }
    },
  };
}

function reconcileGuestCart(lines: GuestCartLine[], quote: CartPayload): GuestCartLine[] {
  const quoted = new Map(quote.lines.map((line) => [line.variant_id, line]));

  return lines
    .map((line) => {
      const server = quoted.get(line.variantId);
      if (!server || server.blocking_issues.some((i) => i.code === 'unavailable' || i.code === 'out_of_stock')) {
        return null;
      }
      if (server.max_quantity !== null && line.quantity > server.max_quantity) {
        return { ...line, quantity: server.max_quantity };
      }
      return line;
    })
    .filter((line): line is GuestCartLine => line !== null);
}
