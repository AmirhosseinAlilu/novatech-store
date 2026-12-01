import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { checkoutApi } from './api';
import { useCheckoutStore } from '@/stores/checkoutStore';
import { useGuestCartStore } from '@/stores/guestCartStore';
import { cartKeys } from '@/features/cart/queries';
import type { AddressPayload } from './types';

/**
 * The checkout's query surface.
 *
 * Provinces/cities are stable enough to be cached for the session; the
 * address list is the user's own and is invalidated on every write; the
 * summary is derived from the store's current choices and is kept fresh by
 * the key carrying those choices.
 */

export const checkoutKeys = {
  all: ['checkout'] as const,
  provinces: () => [...checkoutKeys.all, 'provinces'] as const,
  cities: (provinceId: number) => [...checkoutKeys.all, 'cities', provinceId] as const,
  addresses: () => ['addresses', 'mine'] as const,
  summary: (addressId: number | null, shipping: string | null, coupon: string | null) =>
    [...checkoutKeys.all, 'summary', addressId, shipping, coupon] as const,
  order: (number: string) => [...checkoutKeys.all, 'order', number] as const,
};

/** All provinces — near-static, safe to cache for the session. */
export function useProvinces() {
  return useQuery({
    queryKey: checkoutKeys.provinces(),
    queryFn: checkoutApi.provinces,
    staleTime: 30 * 60_000,
  });
}

/** One province's cities, once a province is picked. */
export function useCities(provinceId: number | null | undefined) {
  return useQuery({
    queryKey: checkoutKeys.cities(provinceId ?? 0),
    queryFn: () => checkoutApi.cities(provinceId!),
    enabled: provinceId !== null && provinceId !== undefined && provinceId > 0,
    staleTime: 30 * 60_000,
  });
}

/** The caller's own addresses. */
export function useAddresses() {
  return useQuery({
    queryKey: checkoutKeys.addresses(),
    queryFn: checkoutApi.addresses,
  });
}

/** Save a new address. */
export function useStoreAddress() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: AddressPayload) => checkoutApi.storeAddress(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: checkoutKeys.addresses() });
    },
  });
}

/** Edit an address. */
export function useUpdateAddress() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<AddressPayload> }) =>
      checkoutApi.updateAddress(id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: checkoutKeys.addresses() });
    },
  });
}

/** Remove an address. */
export function useDestroyAddress() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => checkoutApi.destroyAddress(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: checkoutKeys.addresses() });
    },
  });
}

/**
 * The priced preview — the answer to "what will this cost" from the same
 * resolver the order itself uses.
 *
 * The key carries the store's choices so a changed answer is a new query,
 * not a stale one; the returned `grand_total` is what the order's
 * `expected_total` should be.
 */
export function useCheckoutSummary() {
  const addressId = useCheckoutStore((s) => s.addressId);
  const shippingMethodCode = useCheckoutStore((s) => s.shippingMethodCode);
  const couponCode = useCheckoutStore((s) => s.couponCode);

  return useQuery({
    queryKey: checkoutKeys.summary(addressId, shippingMethodCode, couponCode),
    queryFn: () =>
      checkoutApi.summary({
        address_id: addressId,
        shipping_method_code: shippingMethodCode,
        coupon_code: couponCode,
      }),
  });
}

/** One order by its public number. */
export function useOrder(number: string | undefined) {
  return useQuery({
    queryKey: checkoutKeys.order(number ?? ''),
    queryFn: () => checkoutApi.order(number!),
    enabled: !!number,
  });
}

/** Place the order — the moment the customer commits. */
export function usePlaceOrder() {
  const queryClient = useQueryClient();
  const reset = useCheckoutStore((s) => s.reset);

  return useMutation({
    mutationFn: ({ idempotencyKey, ...payload }: Parameters<typeof checkoutApi.placeOrder>[0] & { idempotencyKey: string }) =>
      checkoutApi.placeOrder(payload, idempotencyKey),
    onSuccess: () => {
      reset();
      useGuestCartStore.getState().clear();
      queryClient.invalidateQueries({ queryKey: checkoutKeys.all });
      queryClient.invalidateQueries({ queryKey: cartKeys.all });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

/** Start a payment on an order. */
export function useInitiatePayment() {
  return useMutation({
    mutationFn: ({ number, gateway }: { number: string; gateway?: string }) =>
      checkoutApi.initiatePayment(number, gateway),
  });
}

/** Cancel the caller's own order. */
export function useCancelOrder() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (number: string) => checkoutApi.cancelOrder(number),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: checkoutKeys.all });
    },
  });
}
