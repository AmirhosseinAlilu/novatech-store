import { http } from '@/lib/http';
import type { ApiResponse } from '@/types/api';
import type {
  Address,
  AddressPayload,
  CheckoutSummary,
  City,
  InitiatePaymentResult,
  MockPaymentInfo,
  Order,
  Province,
} from './types';

/**
 * The checkout API surface — provinces/cities/addresses, the priced
 * summary, order placement, payment initiation, and the mock gateway's
 * page data.
 *
 * Each call unwraps `response.data.data` — the envelope's payload — so a
 * caller gets the resource itself (a `CheckoutSummary`, an `Order`), not
 * the wrapper. Errors still arrive as `ApiError` via the interceptor.
 */

export const checkoutApi = {
  /** All provinces — the address form's first select. */
  provinces: () =>
    http.get<ApiResponse<Province[]>>('/provinces').then((res) => res.data),

  /** One province's cities — the dependent second select. */
  cities: (provinceId: number) =>
    http
      .get<ApiResponse<City[]>>(`/provinces/${provinceId}/cities`)
      .then((res) => res.data),

  /** The caller's saved addresses. */
  addresses: () =>
    http.get<ApiResponse<Address[]>>('/addresses').then((res) => res.data),

  /** Save a new address. */
  storeAddress: (payload: AddressPayload) =>
    http.post<ApiResponse<Address>>('/addresses', payload).then((res) => res.data),

  /** Edit an existing address. */
  updateAddress: (id: number, payload: Partial<AddressPayload>) =>
    http
      .patch<ApiResponse<Address>>(`/addresses/${id}`, payload)
      .then((res) => res.data),

  /** Remove an address. */
  destroyAddress: (id: number) => http.delete(`/addresses/${id}`).then(() => undefined),

  /**
   * The priced preview — what the order will cost before it exists.
   * Stateless: asking for a price never creates an order or a coupon usage.
   */
  summary: (input: {
    address_id?: number | null;
    shipping_method_code?: string | null;
    coupon_code?: string | null;
  }) =>
    http
      .post<ApiResponse<CheckoutSummary>>('/checkout/summary', input)
      .then((res) => res.data),

  /**
   * Turn the server cart into an order.
   *
   * `idempotencyKey` is the caller's dedup token — a retried request, a
   * double-click, or a dropped connection answers the same order instead of
   * a second one.
   */
  placeOrder: (
    payload: {
      address_id: number;
      shipping_method_code: string;
      expected_total: number;
      coupon_code?: string | null;
      note?: string | null;
      gateway?: string | null;
    },
    idempotencyKey: string,
  ) =>
    http
      .post<ApiResponse<Order>>('/checkout/orders', payload, {
        headers: { 'Idempotency-Key': idempotencyKey },
      })
      .then((res) => res.data),

  /** One order by its public number — owner only. */
  order: (number: string) =>
    http.get<ApiResponse<Order>>(`/orders/${number}`).then((res) => res.data),

  /** Cancel the caller's own order. */
  cancelOrder: (number: string) => http.post(`/orders/${number}/cancel`).then(() => undefined),

  /**
   * Start a payment — the answer is where to send the customer's browser,
   * never a card form.
   */
  initiatePayment: (number: string, gateway?: string) =>
    http
      .post<ApiResponse<InitiatePaymentResult>>(`/orders/${number}/pay`, { gateway })
      .then((res) => res.data),

  /** The mock gateway's page data — dev only. */
  mockPayment: (authority: string) =>
    http
      .get<ApiResponse<MockPaymentInfo>>(`/payments/mock/${authority}`)
      .then((res) => res.data),
};
