import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type {
  Invoice,
  OrderDetail,
  OrderListItem,
  OrderStatusGroup,
} from './types';

export interface OrderListResult {
  items: OrderListItem[];
  meta: PaginationMeta & { counts: Record<string, number> };
}

/**
 * The orders API surface — the customer's own history.
 *
 * `http.get<ApiResponse<T>>` describes the response body — the envelope
 * itself — so `res.data` is `{success, data, meta, errors}` and callers
 * unwrap `.data` the way every other feature does.
 */
export const ordersApi = {
  /**
   * The caller's orders, paginated and filterable.
   */
  list: (params: {
    status?: OrderStatusGroup;
    q?: string;
    page?: number;
    per_page?: number;
  }): Promise<OrderListResult> =>
    http
      .get<ApiResponse<OrderListItem[]>>('/orders', {
        params: {
          status: params.status === 'all' ? undefined : params.status,
          q: params.q || undefined,
          page: params.page,
          per_page: params.per_page,
        },
      })
      .then((res) => ({
        items: res.data.data ?? [],
        meta: res.data.meta as OrderListResult['meta'],
      })),

  /**
   * One order by its public number. `meta.server_time` is the server's
   * clock, so the client's countdown survives a skewed device clock.
   */
  show: (number: string) =>
    http
      .get<ApiResponse<OrderDetail>>(`/orders/${number}`)
      .then((res) => ({
        order: res.data.data,
        serverTime: (res.data.meta as { server_time?: string } | undefined)?.server_time ?? null,
      })),

  /**
   * The invoice document — only for paid-or-later orders.
   */
  invoice: (number: string) =>
    http
      .get<ApiResponse<Invoice>>(`/orders/${number}/invoice`)
      .then((res) => res.data.data),
};
