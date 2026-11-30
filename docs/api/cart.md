# Cart API

The caller's own cart — one per user, created lazily on the first add. Every
endpoint is behind `auth:sanctum`; the cart is a customer's own, never named
by a client.

The payload is the priced shape `CartPricingService::build()` produces:
`{ lines, summary }` with the same fields whether the caller is a logged-in
user or a guest quoting their basket.

## GET `/api/v1/cart`

The caller's cart.

### Response

```json
{
  "success": true,
  "data": {
    "lines": [
      {
        "variant_id": 12,
        "product": {
          "id": 3,
          "name": "Smartphone",
          "slug": "phone",
          "image": { "url": "…", "alt": "…" },
          "brand": "Samsung"
        },
        "variant": { "sku": "PH-001", "attributes": [{ "name": "Color", "value": "Black" }] },
        "quantity": 2,
        "unit_price": 69900,
        "original_unit_price": 74900,
        "discount_percent": 7,
        "line_total": 139800,
        "in_stock": true,
        "available_quantity": 7,
        "max_quantity": 7,
        "blocking_issues": [],
        "warnings": [{ "code": "price_changed", "from": 64900, "to": 69900 }]
      }
    ],
    "summary": {
      "lines_count": 1,
      "total_quantity": 2,
      "subtotal": 149800,
      "discount_total": 10000,
      "total": 139800,
      "has_blocking_issues": false
    }
  },
  "meta": {},
  "errors": []
}
```

`unit_price` is the live price — the card and the cart agree.
`original_unit_price` is the "was" figure when a discount exists.
`available_quantity` is capped at **10** for exposure; the cart never leaks
the real stock. `max_quantity` is the line's own ceiling.
`blocking_issues` and `warnings` are codes, not display text.

## POST `/api/v1/cart/items`

Put a variant in the cart. `{ variant_id, quantity }` — no `price` field is
read or honoured; the backend is the only source of truth for price.

Adding an existing variant increments its quantity through the unique
index — a double-add is an increment, not a duplicate row.

### Errors

| Status | Code | When |
|---|---|---|
| 409 | `insufficient_stock` | requested quantity exceeds available |
| 422 | `cart_limit_reached` | the cart is already at `max_lines` |
| 422 | `variant_required` | product has several buyable variants |
| 422 | `unavailable` | variant is inactive or the product is unpublished |

## PATCH `/api/v1/cart/items/{variant}`

Set a line's quantity — absolute, not delta. `0` is a **422**; delete is the
explicit job of `DELETE`.

## DELETE `/api/v1/cart/items/{variant}`

Remove a line. Idempotent — a second delete answers 204.

## DELETE `/api/v1/cart`

Empty the cart. The cart itself stays; the response is 204.

## POST `/api/v1/cart/merge`

Fold a guest cart into the caller's own. The merge is idempotent by design:
the final quantity for each variant is the larger of what the server already
has and what the guest sent, capped at the stock limit. Retrying the same
merge produces the same cart — a retried login or a second tab cannot double
quantities.

The response is the cart plus `meta.merge: { merged, adjusted, rejected }` —
the caller learns what changed and what did not merge, without the whole
thing failing because one guest line was stale.

## POST `/api/v1/cart/sanitize`

Fix the cart — clamp over-stock quantities, drop unavailable lines. The
response is the cart plus `meta.sanitized: { removed, clamped }`.

## POST `/api/v1/cart/quote`

A stateless priced preview — a guest's basket priced without an account or a
write. Unknown variants are returned as lines with `blocking_issues:
["unavailable"]` rather than failing the request.

## Rate limits

| Limiter | Requests/min |
|---|---|
| `cart` | 60 |
| `wishlist` | 60 |
| `compare` | 60 |
