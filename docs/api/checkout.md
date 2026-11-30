# Checkout API

Phase 9. Turns the caller's server-side cart into an order, prices it the
same way every time, and hands the customer to a payment gateway.

All endpoints live under `/api/v1`. Every authenticated endpoint requires
the Sanctum SPA session — the cart, the addresses, and the orders are all
resolved from the caller's session, never from a `user_id` the request
carries.

## The flow

```
POST /checkout/summary   → see the price (stateless, repeatable)
POST /checkout/orders    → create the order (Idempotency-Key required)
POST /orders/{n}/pay     → get the gateway redirect
GET  /payments/{gw}/cb  → bank redirects the browser here → frontend result page
GET  /orders/{n}        → order detail (owner only)
POST /orders/{n}/cancel → cancel an unpaid order
```

## POST `/api/v1/checkout/summary`

Auth required. Reads the caller's **server cart** (never the request body),
prices it, and returns what the order would cost. Writes nothing — safe to
call as often as the UI wants, on every address/shipping/coupon change.

### Request

```json
{
  "address_id": 12,
  "shipping_method_code": "standard",
  "coupon_code": "WELCOME10"
}
```

All fields optional. `address_id` must be one of the caller's own addresses
(422 `address_not_found` otherwise). `coupon_code` is normalised — Unicode digits
and confusable characters fold before lookup.

### Response

```json
{
  "success": true,
  "data": {
    "lines": [ /* same shape as GET /cart lines, plus coupon_discount + tax_amount */ ],
    "subtotal": 20000,
    "product_discount_total": 0,
    "coupon_code": "WELCOME10",
    "coupon_discount_total": 1000,
    "coupon_error": null,
    "shipping_total": 1500,
    "tax_total": 0,
    "grand_total": 20500,
    "shipping_options": [
      {
        "code": "standard", "name": "Standard Ground Shipping",
        "cost": 1500, "free_over": 50000,
        "estimated_days_min": 3, "estimated_days_max": 5,
        "available": true
      }
    ],
    "has_blocking_issues": false,
    "open_orders_count": 0
  },
  "meta": {},
  "errors": []
}
```

`coupon_error` is a code, not a failure — the summary still answers 200 so
the UI can show "code not found" next to the input while keeping totals.

Errors: `401` guest · `422 cart_empty` · `422 address_not_found`.

## POST `/api/v1/checkout/orders`

Auth required. Creates the order. **Requires the `Idempotency-Key` header**
(any non-empty string, e.g. a UUID minted per checkout session).

### Request

```json
{
  "address_id": 12,
  "shipping_method_code": "standard",
  "coupon_code": "WELCOME10",
  "expected_total": 20500,
  "note": "Please deliver in the evening",
  "gateway": null
}
```

`expected_total` is required — it is the `grand_total` the summary showed.
The server recomputes everything under row locks; if the numbers disagree
the order is **not** created (`409`/`422 totals_changed`), so a customer is
never charged a price they did not see. `gateway` defaults to
`shop.payment.default_gateway`.

### Response `201`

`OrderResource` — the order with items and the pending payment. On a retry
with the same `Idempotency-Key` and same payload, the response is `200`
with header `Idempotent-Replayed: true` and the original order — not a
duplicate.

### Errors (422, in the envelope's `errors[].message` as the code)

| Code | Meaning |
|------|--------|
| `idempotency_key_required` | Header missing (returned before the action) |
| `idempotency_key_reused` | Same key, different payload |
| `cart_empty` | Server cart has no lines |
| `cart_has_issues` | A line became unbuyable (inactive, delisted) |
| `address_required` | Address missing or not the caller's |
| `shipping_method_unavailable` | Method inactive or province not served |
| `insufficient_stock` | A line's `available` dropped below quantity |
| `coupon_*` | See the coupon code table below |
| `totals_changed` | `expected_total` ≠ server recomputation |
| `too_many_open_orders` | ≥ `shop.checkout.max_open_orders_per_user` unpaid orders |

The placement runs in `DB::transaction(..., 3)` with locks taken in a fixed
order (coupon → variants sorted by id → order → payment), so a failure
leaves nothing behind and two racing checkouts cannot deadlock.

## GET `/api/v1/orders/{order}`

Auth required, owner only. Route-binds `Order` by `number` — the public,
non-sequential identifier. A stranger's order answers `404`, not `403`,
so the endpoint does not confirm whether a number exists.

Response: `OrderResource` with `items` and `payments` loaded.

## POST `/api/v1/orders/{order}/cancel`

Auth required, owner only. Cancels a `pending`/`awaiting_payment` order:
releases the reserved stock, releases the coupon usage, cancels payment
attempts never handed to a gateway, and writes the `order_status_histories`
row — all in one transaction. A paid order answers `422 cannot_cancel`.
Returns `204`.

## POST `/api/v1/orders/{order}/pay`

Auth required, owner only. Starts (or reuses) a payment attempt.

### Response

```json
{
  "success": true,
  "data": {
    "payment": { "id": 4, "reference": "…", "amount": 1950000 },
    "redirect": { "url": "http://localhost:5173/payment/mock/…", "method": "GET" }
  },
  "meta": {}, "errors": []
}
```

The client follows `redirect` verbatim — `GET` via `location.assign`, or a
`POST` with `fields` via a hidden form (see `redirectToGateway`). A pending
attempt that already went to the gateway is reused so the customer lands on
the same session; a `failed`/`cancelled` attempt yields a fresh `reference`.

Errors: `404` not the caller's order · `422 cannot_pay` when the order is
not payable (paid already, cancelled, or past `expires_at`).

## Coupon error codes

Returned both by summary (`coupon_error`) and order placement (`422`):

| Code | Trigger |
|------|---------|
| `coupon_not_found` | Code does not exist (post-normalisation) |
| `coupon_inactive` | `is_active` false |
| `coupon_not_started` | `starts_at` in the future |
| `coupon_expired` | `expires_at` in the past |
| `coupon_min_order_not_met` | Effective subtotal below `min_order_amount` (meta carries `required_amount`) |
| `coupon_usage_limit_reached` | Global `usage_limit` spent (unreleased usages) |
| `coupon_user_limit_reached` | Per-user `usage_limit_per_user` spent |
| `coupon_not_applicable` | Restricted coupon matched no cart line |

## Inventory semantics

`available = stock − reserved`. Placing an order reserves; paying commits
(stock and reserved both decrement); cancelling releases. Every movement
writes an `inventory_transactions` row, and `UNIQUE(order_item_id, type)`
makes a double-reserve or double-release on a line impossible. A late
payment success after cancellation re-reserves without `order_item_id` (to
clear the unique index) and marks `requires_refund` if stock cannot be
recovered.
