import { http } from '@/lib/http';
import type { CartPayload, MergeReport, SanitizeReport } from './types';
import type { ApiResponse } from '@/types/api';

/**
 * The cart API surface.
 *
 * Authenticated calls hit /cart directly; the guest paths (quote, merge)
 * are exercised through `states` there as well. The API contract is the
 * same envelope the catalogue reads — data, meta, errors — because the
 * interceptor already knows how to unwrap it.
 */
export const cartApi = {
  /**
   * The caller's own cart.
   */
  show: () => http.get<ApiResponse<CartPayload>>('/cart').then((res) => res.data),

  /**
   * Add a variant to the caller's cart.
   */
  add: (variantId: number, quantity: number) =>
    http
      .post<{ data: ApiResponse<CartPayload> }>('/cart/items', { variant_id: variantId, quantity })
      .then((res) => res.data.data),

  /**
   * Set a line's quantity — absolute, not delta.
   */
  update: (variantId: number, quantity: number) =>
    http
      .patch<{ data: ApiResponse<CartPayload> }>(`/cart/items/${variantId}`, { quantity })
      .then((res) => res.data.data),

  /**
   * Remove a line.
   */
  remove: (variantId: number) => http.delete(`/cart/items/${variantId}`).then(() => undefined),

  /**
   * Empty the cart.
   */
  clear: () => http.delete('/cart').then(() => undefined),

  /**
   * Fold a guest cart into the caller's own.
   */
  merge: (items: Array<{ variant_id: number; quantity: number }>) =>
    http
      .post<{ data: ApiResponse<CartPayload>; meta: { merge: MergeReport } }>('/cart/merge', { items })
      .then((res) => res.data.data as unknown as ApiResponse<CartPayload> & { merge: MergeReport }),

  /**
   * Fix stale lines — clamp and prune.
   */
  sanitize: () =>
    http
      .post<{ data: ApiResponse<CartPayload>; meta: { sanitized: SanitizeReport } }>('/cart/sanitize')
      .then((res) => res.data.data as unknown as ApiResponse<CartPayload> & { sanitized: SanitizeReport }),

  /**
   * A stateless price preview — a guest's basket priced without an account.
   */
  quote: (items: Array<{ variant_id: number; quantity: number }>) =>
    http
      .post<ApiResponse<CartPayload>>('/cart/quote', { items })
      .then((res) => res.data),
};
