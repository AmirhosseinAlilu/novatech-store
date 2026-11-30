# Payments API

Phase 9. How an order's money moves from "pending" to "paid" — and the one
endpoint that is deliberately **not** behind `auth:sanctum`.

## The abstraction

`PaymentGatewayInterface` (`app/Contracts`) is what a provider implements:

| Method | Contract |
|--------|----------|
| `code()` | The short key — `'mock'`, `'zarinpal'`, … |
| `initiate(Payment)` | Returns `{ redirect: {url, method, fields?}, gateway_reference }` — where to send the browser |
| `verify(Payment, payload)` | Returns `{status: 'successful'|'failed'|'cancelled', gateway_reference, amount, meta}` — **the provider's own answer**, never the query string's claim |
| `refund(Payment)` | `never` — Phase 12 concern |

`PaymentGatewayManager` resolves a code to an implementation and answers
`available($code)`. Adding a real provider is a config entry plus a class —
no changes to the checkout.

## POST `/api/v1/orders/{order}/pay`

Auth, owner only. See `checkout.md`. Returns the `redirect` the client
hands to `redirectToGateway`.

- A `pending` payment that was already initiated is **reused** — the gateway
  session is still open, and starting a second would fork the payment.
- A `pending` attempt that was created at order time but never initiated
  (the placeholder row) is initiated in place.
- A `failed`/`cancelled` attempt produces a **new** payment row with a
  fresh `reference` — the audit trail keeps each attempt separate.

## GET|POST `/api/v1/payments/{gateway}/callback`

**Not authenticated.** The bank POSTs or redirects the customer's browser
here cross-site — there is no session cookie, no CSRF token. Authenticity
comes from `verify()` asking the provider, never from the request.

`{gateway}` selects the provider. `ref` (query or body) is the payment's
`reference` — a 32-char random token, not a sequential id, so the callback
URL is not guessable.

The handler, inside a transaction:

1. Looks the payment up by `ref`. Unknown → log warning, redirect to the
   result page with `payment=failed`.
2. Locks the payment + order. A **terminal** payment (already
   `successful`/`failed`/`cancelled`) is a no-op — the bank's retry cannot
   double-pay.
3. `verify()` the payment. An `amount` that does not match what was
   initiated is treated as a failure and logged critical.
4. **Successful** → commit each line's reserved stock (`stock −= qty`,
   `reserved −= qty`), release the coupon usage, transition the order to
   `paid`, fire `OrderPaid` after commit.
5. **Failed/cancelled** → payment row updated, `PaymentFailed` fired. The
   order stays `awaiting_payment` so the customer can retry within the
   window.
6. **Late success** — the order was already cancelled (expired) before this
   callback landed. The action tries to re-reserve and commit stock
   (`cancelled → paid` is the one legal escape from cancelled). If stock is
   gone it still records the payment as successful but sets
   `requires_refund = true` and logs critical — the money is real, the
   fulfilment is a manual problem.

Always responds with a `RedirectResponse` to the frontend result page:
`{FRONTEND_URL}/checkout/result/{order.number}?payment=success|failed`.

## GET `/api/v1/payments/mock/{authority}`

The mock provider's data for the SPA's stand-in payment page. Returns
`{amount, order_number, reference}`. **404s in every non-dev context** —
the mock gateway refuses to resolve and the route aborts when
`app()->environment('production')`. The route is registered unconditionally
because the guard lives in the code path, not the route table; a 404 is the
honest answer.

## The mock gateway

`shop.payment.gateways.mock` in `config/shop.php`, `enabled` defaulting to
`env('MOCK_PAYMENT_ENABLED', true)` — but `code()` throws `RuntimeException`
when `app()->environment('production')` regardless of the flag, so the mock
can never answer a real payment even if the env var is left on by mistake.

`initiate` returns a redirect to `{FRONTEND_URL}/payment/mock/{authority}` —
a dev-only SPA route that shows the amount and three outcome buttons.
`verify` reads the `status`/`amount`/`authority` the callback carries,
normalising `success` → `successful` to match `PaymentStatus`.
