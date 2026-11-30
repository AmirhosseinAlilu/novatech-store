# Orders API

Phase 10. The customer's own order history — list, detail, invoice.

All endpoints are `auth:sanctum` and owner-scoped: a stranger's order
answers `404`, never `403`, so the API does not confirm whether a number
exists.

## GET `/api/v1/orders`

The caller's own orders, paginated, newest first (`placed_at DESC, id DESC`).

### Query params

| Param | Values | Default |
|-------|--------|---------|
| `status` | `all`, `open`, `processing`, `shipped`, `delivered`, `cancelled`, `refunded` | `all` |
| `q` | order-number prefix, 3–20 chars — Unicode digits folded, case-folded | — |
| `page` | ≥1 | 1 |
| `per_page` | 1–50 | `shop.orders.per_page_default` (10) |

Invalid `status` ⇒ `422`. `q` is a **prefix** match on `orders.number` —
the customer types the number from their confirmation.

Status groups: `open` = `pending|awaiting_payment`, `processing` =
`paid|processing|packed`, `shipped` = `shipped`, `delivered` = `delivered`,
`cancelled` = `cancelled|failed`, `refunded` = `refunded`.

### Response

```json
{
  "success": true,
  "data": [{
    "number": "ABC123TEST",
    "status": "awaiting_payment",
    "status_label": "awaiting_payment",
    "grand_total": 20500,
    "items_count": 2,
    "items_preview": [{ "name": "…", "image_url": "…" }],
    "placed_at": "2026-10-17T10:00:00+00:00",
    "expires_at": "2026-10-17T10:30:00+00:00",
    "can_pay": true,
    "can_cancel": true
  }],
  "meta": {
    "current_page": 1, "per_page": 10, "total": 8, "last_page": 1,
    "counts": { "all": 8, "open": 1, "processing": 2, "shipped": 1, "delivered": 2, "cancelled": 2, "refunded": 0 }
  },
  "errors": []
}
```

No address, phone, `idempotency_key`, `request_hash` or gateway references
in the list — those are the detail's business.

`expires_at` only while the order is `awaiting_payment`. `can_pay` =
awaiting_payment + not expired + at least one gateway enabled. `can_cancel`
= `pending|awaiting_payment`. `meta.counts` comes from one grouped query —
the tabs' numbers without an extra query per tab.

## GET `/api/v1/orders/{number}`

Owner only. The full order — every number from the Phase 9 snapshots, plus
the Phase 10 presentation fields.

### Response

```json
{
  "success": true,
  "data": {
    "id": 7, "number": "ABC123", "status": "paid",
    "subtotal": 20000, "product_discount_total": 0,
    "coupon_discount_total": 1000, "coupon_code": "WELCOME10",
    "shipping_total": 1500, "tax_total": 0, "grand_total": 20500,
    "shipping": { "method_code": "standard", "method_name": "Standard Ground Shipping", "cost": 1500 },
    "address": { "recipient_name": "…", "province": "California", "city": "San Francisco", "address_line": "…", "postal_code": "…" },
    "customer": { "name": "…", "email": "…" },
    "customer_note": null,
    "expires_at": null, "placed_at": "…", "paid_at": "…",
    "items": [{
      "id": 9, "product_id": 3, "variant_id": 12,
      "product_name": "…", "variant_label": "…", "sku": "…",
      "quantity": 2, "unit_price": 9500, "original_unit_price": 10000,
      "line_subtotal": 20000, "line_discount": 0, "coupon_discount": 1000,
      "tax_amount": 0, "line_total": 19000,
      "product_slug": "phone-x" | null,
      "image_url": "…", "attributes": [{ "name": "Color", "value": "Black" }]
    }],
    "payment": { "status": "successful", "gateway": "mock", "amount": 20500, "paid_at": "…", "attempts_count": 1 },
    "timeline": [
      { "code": "placed", "reached_at": "…" },
      { "code": "awaiting_payment", "reached_at": "…" },
      { "code": "paid", "reached_at": "…" },
      { "code": "cancelled", "reached_at": "…", "reason": "user_cancelled" }
    ],
    "shipment": { "carrier": "UPS", "tracking_code": "…", "shipped_at": "…", "delivered_at": null },
    "can_pay": false, "can_cancel": false, "invoice_available": true
  },
  "meta": { "server_time": "2026-10-17T10:05:00+00:00" },
  "errors": []
}
```

`product_slug` is `null` when the product no longer exists or is no longer
published — a link to a 404 is worse than no link. `timeline` is the
whitelist mapping `OrderTimelinePresenter` emits: `{code, reached_at}` plus
`reason` only on `cancelled`/`refunded` — never the history row's actor,
note or meta. `meta.server_time` is the server's clock so the client can
correct for device skew on the `expires_at` countdown.

## GET `/api/v1/orders/{number}/invoice`

Owner only. The invoice document — printable, all snapshots.

Status ∈ `{paid, processing, packed, shipped, delivered, refunded}` ⇒
`200`; anything else ⇒ `409 invoice_not_available`.

### Response

```json
{
  "success": true,
  "data": {
    "invoice_number": "INV-ABC123",
    "issued_at": "2026-10-17T10:00:00+00:00",
    "refunded": false,
    "seller": { "name": "…", "legal_name": "…", "economic_code": "…", "national_id": "…", "address": "…", "phone": "…", "email": "…", "website": "…" },
    "buyer": { "name": "…", "phone": "…", "province": "…", "city": "…", "address_line": "…", "postal_code": "…" },
    "items": [{ "name": "…", "variant_label": "…", "sku": "…", "quantity": 2, "unit_price": 950000, "line_discount": 0, "coupon_discount": 100000, "line_total": 1900000 }],
    "totals": { "subtotal": 2000000, "product_discount_total": 0, "coupon_discount_total": 100000, "coupon_code": "WELCOME10", "shipping_total": 50000, "tax_total": 0, "grand_total": 1950000 },
    "payment": { "method": "mock", "paid_at": "…", "masked_reference": "…abcd" },
    "footer_note": ""
  },
  "meta": {}, "errors": []
}
```

`invoice_number` is deterministic — `INV-{order.number}`. The seller block
is `shop.seller` config. `masked_reference` is the last 4 of the payment's
reference only — never the full callback token. `refunded: true` on a
refunded order so the page can flag it.
