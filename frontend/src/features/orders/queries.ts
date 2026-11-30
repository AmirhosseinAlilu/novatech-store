import { useQuery } from '@tanstack/react-query';
import { ordersApi } from './api';
import type { OrderStatusGroup } from './types';

/**
 * The orders' query surface — server state only, never a store.
 */

export const orderKeys = {
  all: ['orders'] as const,
  list: (params: { status?: OrderStatusGroup; q?: string; page?: number }) =>
    [...orderKeys.all, 'list', params] as const,
  detail: (number: string) => [...orderKeys.all, 'detail', number] as const,
  invoice: (number: string) => [...orderKeys.all, 'invoice', number] as const,
};

/**
 * The caller's orders, paginated.
 */
export function useOrders(params: { status?: OrderStatusGroup; q?: string; page?: number }) {
  return useQuery({
    queryKey: orderKeys.list(params),
    queryFn: () => ordersApi.list(params),
    placeholderData: (previous) => previous,
  });
}

/**
 * One order — the detail page's source.
 */
export function useOrderDetail(number: string | undefined) {
  return useQuery({
    queryKey: orderKeys.detail(number ?? ''),
    queryFn: () => ordersApi.show(number!),
    enabled: !!number,
  });
}

/**
 * The invoice — separate key because it is only fetched when the page
 * actually renders, not eagerly alongside the detail.
 */
export function useOrderInvoice(number: string | undefined) {
  return useQuery({
    queryKey: orderKeys.invoice(number ?? ''),
    queryFn: () => ordersApi.invoice(number!),
    enabled: !!number,
    retry: (failureCount, error: unknown) => {
      if (error instanceof Error && 'status' in error && (error as { status?: number }).status === 409) {
        return false;
      }
      return failureCount < 2;
    },
  });
}
