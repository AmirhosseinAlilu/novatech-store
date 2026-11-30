# Backend architecture

## Stack

| Piece | Version / choice |
|-------|------------------|
| PHP | 8.2+ (this machine: 8.2.8 via Laragon) |
| Laravel | 12.x |
| Database | MySQL 8, InnoDB, `utf8mb4` / `utf8mb4_unicode_ci` |
| REST base path | `/api/v1` |
| Auth | Laravel Sanctum (SPA cookies) |
| Validation | Form Requests |
| Serialization | API Resources |
| Authorization | Policies |
| Tests | Pest |
| Formatter | Laravel Pint |

Created in **Phase 2**, extended in **Phase 3** (authentication) and **Phase 4** (the product catalog). This file is the contract for that work.

## Catalog configuration

`config/catalog.php` holds every catalog tunable that is not a secret, so the values are greppable and testable rather than scattered as literals:

| Key | What it decides |
|-----|-----------------|
| `pagination.default_per_page`, `pagination.max_per_page` | Page size and the ceiling the Form Requests reject above |
| `sorts` | The `?sort=` whitelist: token → column + direction. A request value is only ever a **key** into this map, never interpolated into an `orderBy` |
| `default_sort` | What an absent or unknown `sort` falls back to |
| `search.min_length`, `search.max_length` | Bounds on `?search=` |
| `images.disk`, `images.max_kilobytes`, `images.allowed_mimes` | Image upload policy — see `docs/api/overview.md` for why `allowed_mimes` holds extensions rather than MIME subtypes |
| `max_category_depth` | How far the ancestor walk climbs before giving up |

## Laravel 12 skeleton notes

Laravel 12 has no `app/Http/Kernel.php` and no `RouteServiceProvider`. Bootstrap lives in `bootstrap/app.php`, which wires routing, middleware, and exceptions through `withRouting()`, `withMiddleware()`, and `withExceptions()`.

Two consequences worth remembering:

- The `api` middleware group is `EnsureFrontendRequestsAreStateful` (because `statefulApi()` is on), then `throttle:api`, then `SubstituteBindings`. Nothing else is in it by default.
- Laravel ships **no** default `api` rate limiter. `AppServiceProvider` defines it. Removing that definition makes `throttle:api` throw, not silently unthrottle.

## Layers and purpose

| Layer | Purpose |
|-------|---------|
| Routes | HTTP verbs, URI, middleware groups |
| Middleware | Auth, throttle, role gate |
| Form Requests | Validation and authorization hooks |
| Controllers | Orchestrate one HTTP use case; no pricing/stock math |
| Actions | One write use case (`PlaceOrder`, `AddCartItem`, `ReserveStock`) |
| Services | Shared domain (pricing engine, inventory ledger) |
| Models | Persistence and relationships |
| Policies | Per-model authorization (IDOR prevention) |
| API Resources | Stable JSON matching the API contract |
| Enums | Order, payment, shipment, inventory reasons |
| Exceptions | Domain errors mapped to HTTP status |
| Jobs | Email, image variants, payment verify (later) |
| Support | Money formatting helpers that never change stored integer cents |

Do **not** add a repository interface over Eloquent unless a second persistence backend appears.

Do **not** create `app/Domains/` until a bounded context is large enough to isolate. Default is `app/Actions`, `app/Services`, `app/Models`.

### What exists right now

Phase 2 created only what the foundation needed; Phase 3 filled the auth slice of it, and Phase 4 the catalog slice.

| Directory | Today |
|-----------|-------|
| `app/Actions/Auth` | `RegisterUser`, `LoginUser`, `LogoutUser`, `SendPasswordResetLink`, `ResetUserPassword`, `ChangeUserPassword` |
| `app/Actions/Catalog` | 22 classes: one write use case each (`CreateProduct`, `UpdateProductVariant`, `UploadProductImage`, …) plus the one read that owns policy rather than just a query — `ListProducts` |
| `app/Enums` | `UserRole`, `ProductStatus`, `AttributeType` |
| `app/Http/Resources` | `UserResource`, `CategoryResource` (with a `tree()` helper), `BrandResource`, `ProductResource`, `ProductVariantResource`, `ProductImageResource`, `AttributeResource`, `AttributeValueResource` |
| `app/Http/Requests` | `Auth/`, and `Catalog/` — one Form Request per write endpoint, plus `ListProductsRequest` and `ListBrandsRequest` for the two filtered reads |
| `app/Http/Middleware` | `RequireStatefulSession`, `EnsureUserHasRole` |
| `app/Http/Controllers/Api/V1` | `Public/Catalog` (6 read controllers) and `Admin/Catalog` (21 invokable write controllers), all `final` and invokable |
| `app/Rules` | `ValidAttributeValues` — the one rule that needs more context than a column can express |
| `app/Services` | still empty (`.gitkeep`) — no domain logic is shared by two Actions yet |

**Do not create empty classes just to fill a directory.** A directory earns its first file when it has a real use case, which is exactly how `app/Actions`, `app/Http/Resources` and `app/Rules` stopped being empty.

### Catalog conventions

The patterns Phase 4 settled on, which later phases should follow rather than reinvent:

- **A controller is invokable, `final`, and does one thing.** It resolves the Form Request, calls one Action or runs one read, and returns a Resource through `ApiResponse`. No catalog controller computes a price, walks a tree, or validates anything itself.
- **An Action owns its transaction.** `CreateProduct` writes a product, its category links, its declared axes, its variants and their values inside one `DB::transaction()`. A unique-index violation inside it is translated into a `422` on the field that caused it and the transaction rolls back — a two-variant payload with a duplicate SKU leaves nothing behind.
- **Reads that carry policy are Actions too.** `ListProducts` is a read with no transaction, but it owns three decisions that must not be made anywhere else: which products are visible (`scopePublished`, applied first and unconditionally), what a client may sort by (the `config/catalog.php` whitelist), and how a category filter expands to a subtree. A policy decision spread across two callers is a policy that will disagree with itself.
- **A slug is derived when absent, kept on rename, and reserved after a soft delete.** `App\Support\Slug` is the only place that builds one. `Slug::uniqueRule()` deliberately omits `whereNull('deleted_at')`, because the unique index does — a rule that is friendlier than the index turns a `422` into a `1062` and a `500`.
- **Query parameters that name a record are validated as existing *and* usable.** `?category=` only accepts an active, non-deleted category slug, so a filter cannot be used to probe for unpublished taxonomy.
- **Nothing is ordered by a value that came from the request.** `?sort=` is a key into a config map. This is the difference between a whitelist and a very small SQL injection.
- **Every nested admin route uses `scopeBindings()`.** Without it, `/admin/products/7/variants/99` would edit another product's variant as long as the caller was an admin.
- **Boolean fields are normalised before validation.** A form-encoded client sends `"false"`, and `(bool) "false"` is `true`. The `NormalisesBooleans` trait runs `FILTER_VALIDATE_BOOLEAN` over the named fields on the way in — see `docs/api/overview.md`.
- **Uploads are written through a disk, never to a path and never into a column.** The storage key is generated, the client's filename is discarded, and the row is written after the file with the file removed again if the row write fails.

## Conventions

### Thin controllers

Controllers may: resolve the Form Request, call one Action or a read query, return a Resource.

Controllers may not: compute final price, mutate inventory, apply coupons, or talk to payment gateways directly.

Phase 2's `HealthController` is the shape to copy: `final`, invokable, one method, no constructor dependencies, and all JSON built through `App\Support\ApiResponse`.

### Form Requests

One Form Request per write endpoint. `authorize()` holds the coarse check; fine-grained rules belong in a Policy. Validation messages use clean user-facing codes alongside readable English messages, and the SPA maps structured `code`/`field` pairs for inline form errors.

### API Resources

Every model that leaves the API goes through a Resource. A Resource is the only place that decides which attributes are public, so a new column is private by default and never leaks by accident.

### Actions and Services

- **Action** — one write use case, one public `execute()`/`handle()`, returns a result. Actions own transactions.
- **Service** — stateless domain logic shared by more than one Action (pricing, inventory ledger). A Service that only one Action calls is premature; fold it back in.

### Enums

PHP 8.1 backed enums for closed sets (order status, payment status, inventory movement reason). Persist as strings or ints in MySQL, never as a native `ENUM` column — values get added without a migration.

### Database transactions

A write use case that touches more than one table runs inside `DB::transaction()`, in the **Action**, not the controller and not the model. Keep transactions short: no HTTP calls, no mail, no queue dispatch inside them — dispatch after commit (`DB::afterCommit()` / `ShouldQueue`). Nested calls join the outer transaction; never open a second connection.

Rules that matter for later phases: money movements and inventory reservations must be transactional, and `SELECT … FOR UPDATE` is how we prevent overselling. The database enforces it, not the UI.

## API envelope and errors

One envelope, defined in `App\Support\ApiResponse`:

```json
{ "success": true,  "data": {}, "meta": {}, "errors": [] }
{ "success": false, "data": null, "meta": {}, "errors": [ { "code": "…", "message": "…", "field": null } ] }
```

`meta` is cast to an object so an empty `meta` serializes as `{}`, not `[]`.

`App\Exceptions\ApiExceptionRenderer` is registered from `bootstrap/app.php` with `$exceptions->render(...)`. It maps `ValidationException` → 422, `AuthenticationException` → 401, `AuthorizationException`/`AccessDeniedHttpException` → 403, `ModelNotFoundException`/`NotFoundHttpException` → 404, `MethodNotAllowedHttpException` → 405, other `HttpExceptionInterface` → 400/409/429/503 by status, and everything else → 500 `SERVER_ERROR`.

Two details that will bite anyone who changes it:

- `Handler::render()` runs `mapException()` and then `prepareException()` **before** it calls any `render` callback, so the callback receives the framework's wrapped exception. A `ModelNotFoundException` arrives as a `NotFoundHttpException`, and a `TokenMismatchException` arrives as `HttpException(419)`. The renderer still matches `ModelNotFoundException` explicitly — that is harmless — but do not write a handler that assumes it sees raw exceptions.
- The callback returns `null` for non-API requests, which lets Laravel render normally. Web/HTML behaviour is untouched — do not "simplify" this into a global handler.
- The renderer copies `$e->getHeaders()` onto the response (Phase 3). The envelope is the body contract; `Retry-After` on a `429` and `Allow` on a `405` are headers an HTTP client is entitled to read without parsing it.
- A stale CSRF token therefore answers **`419` with `code: HTTP_ERROR`** — it is a `HttpException` that lands in the `default` arm of `codeForStatus()`. That is the signal for the SPA to re-fetch `/sanctum/csrf-cookie`, not a server error.

Production responses never carry stack traces, SQL, file paths, or config. The 500 `debug` payload is emitted only while `config('app.debug')` is true.

See `docs/api/overview.md` for the full code table.

## Authentication and authorization

- Storefront: Sanctum SPA (`EnsureFrontendRequestsAreStateful`), session cookie, CSRF
- Tokens: only if a future mobile client needs them; not the web default, and none are issued today
- Roles: `customer`, `admin`, `support` — a string column, see [ADR-010](../decisions/ADR-010-role-model.md)
- Permissions: enforced in Policies and middleware, never only in React

Phase 2 installed Sanctum as infrastructure. Phase 3 built the auth surface on it: registration, login, logout, `me`, password change, forgot/reset password. The endpoint contracts live in `docs/api/overview.md`.

### How a request is authenticated

`statefulApi()` puts Sanctum's `EnsureFrontendRequestsAreStateful` at the head of the `api` group, followed by `AuthenticateSession` and the rest of the stateful pipeline. A request whose `Origin`/`Referer` matches `SANCTUM_STATEFUL_DOMAINS` gets a session, CSRF validation and the `web` guard; anything else gets no session at all.

That is why `RequireStatefulSession` exists on `register` and `login`: without a session, `$request->session()` would blow up as an opaque 500. The middleware answers `400 BAD_REQUEST` with a message that says what to fix. Do not remove it, and do not put it on routes that a token client should be able to reach.

`LogoutUser` invalidates the session and regenerates the CSRF token, so the SPA has to fetch `/sanctum/csrf-cookie` again before its next write. That is a contract, not an implementation detail.

### Session invalidation after a password change

Not our code. Sanctum's `AuthenticateSession` stores `password_hash_web` — an HMAC of the password hash — inside each session and re-stores it after every response. Change or reset the password and the current device picks up the new hash from its own response while every other device still holds the old one, fails the check on its next request, and gets a `401`. `PasswordChangeTest` pins the behaviour down; do not add a second mechanism on top of it.

Because `AuthenticateSession` sits **before** `auth:sanctum` in the pipeline, a stale hash produces a `401` even when the guard would otherwise have resolved a user. That is intentional.

### Roles

`UserRole` is a backed enum persisted as a string in `users.role` — never a native MySQL `ENUM` column, so adding a case later needs no migration.

`User::hasRole(...)` is the only place a role decides anything. Reach it through `EnsureUserHasRole`, aliased as `role`:

```php
Route::middleware(['auth:sanctum', 'role:admin'])->group(fn () => …);       // admins only
Route::middleware(['auth:sanctum', 'role:admin,support'])->group(fn () => …); // either
```

Three things about it are deliberate:

- **Alias registration replaces the custom alias map.** `$middleware->alias()` in `bootstrap/app.php` assigns the whole array; the framework's own aliases are merged in separately, so `auth` and `throttle` keep working, but a later phase adding a custom alias must add it to that same call. A second `alias()` call elsewhere silently drops `role`.
- **An unknown role name is a `LogicException`, not a `403`.** A misspelled `role:adminn` would otherwise deny everyone forever with no signal.
- **It answers `401` for a guest** but does not advertise what the route needs, so always pair it with `auth:sanctum`.

`role` is not in `User::$fillable` and no Form Request accepts it, so nothing that arrives over HTTP can set it. Phase 3 ships **no** role-management endpoint: a role changes by editing the database until the admin phase builds one.

### Rate limiting

`AppServiceProvider` defines four limiters. `api` is the blanket ceiling for the whole group; `login`, `register` and `password-reset` are per-IP ceilings applied per route with `throttle:login` and the like. Removing a definition makes `throttle:<name>` throw — it does not silently unthrottle.

These are not the brute-force control. That one is in `LoginUser`: five failed attempts per email + IP per minute, counted in the cache and cleared by a successful sign-in. It counts failures only, so a normal user cannot lock themselves out, and it is keyed by email as well as IP so rotating IPs buys little. A `429` from it carries `Retry-After`.

### Password reset

Laravel's password broker owns token storage, expiry and one-time use; do not reimplement any of it. Two application-level pieces are needed:

- `ResetPassword::createUrlUsing()` in `AppServiceProvider` points the mailed link at `FRONTEND_URL`, because this API has no `password.reset` route. Without it the notification throws `RouteNotFoundException` — but only for addresses that exist, which is both a broken feature and an account-existence oracle.
- `SendPasswordResetLink` discards the broker's status (`RESET_LINK_SENT`, `INVALID_USER`, `RESET_THROTTLED`) and the controller always answers the same 200 body. Surfacing the difference would let anyone test which addresses are registered.

See [ADR-006](../decisions/ADR-006-authentication.md).

## Versioning

All JSON APIs live under `/api/v1`. Breaking changes require `/api/v2`. See [ADR-007](../decisions/ADR-007-api-versioning.md).

`routes/api.php` is registered with `withRouting(api: …)`, so Laravel serves it under `/api`. The `v1` segment is applied inside the file — not by the framework. A route declared as `health` in that file is reachable at `/api/v1/health`.

## CORS

`config/cors.php` reads `CORS_ALLOWED_ORIGINS` from `.env` as a comma-separated allow-list. There is no wildcard default: an unset variable allows nothing. `supports_credentials` is `true` because the SPA sends the session cookie.

## Timezone

`APP_TIMEZONE=UTC` — storage is UTC across every timestamp column, which matches `docs/architecture/database.md`. `APP_DISPLAY_TIMEZONE` configures the business/display timezone for user-facing labels and exports; it is **not** a storage timezone. Setting `APP_TIMEZONE` to a non-UTC offset would write local wall-clock timestamps into MySQL and must be avoided. Localized calendar/date presentation is a frontend UI concern.

## Checkout (Phase 9)

`config/shop.php` holds the checkout tunables: `payment_window_minutes`,
`max_open_orders_per_user`, `note_max_length`, `addresses.max_per_user`,
`tax.rate_percent`, `payment.default_gateway`, and
`payment.gateways.<code>.enabled`.

### The state machine

`OrderStatus` is the only legal set of moves an order can make. Phase 9
uses `pending → awaiting_payment → paid` and `pending|awaiting_payment →
cancelled`; the rest are declared for later phases. One extra move exists:
`cancelled → paid` for a payment that lands *after* the window closed but
while money is real — the gateway callback re-commits stock and resurrects
the order. Every transition goes through `TransitionOrderStatusAction`,
which validates `canTransitionTo`, stamps `paid_at`/`cancelled_at`, and
writes `order_status_histories` in the same transaction.

### Inventory

`available = stock − reserved` on `product_variants`. Three verbs, all in
`InventoryService`, all writing an `inventory_transactions` row:

| Verb | stock | reserved | When |
|------|-------|----------|------|
| reserve | — | += qty | Order placed |
| release | — | −= qty | Cancel / expire |
| commit | −= qty | −= qty | Payment success |

`UNIQUE(order_item_id, type)` makes a double-reserve or double-release on a
line impossible. `CHECK (reserved <= stock)` is the last line of defence.

### Locking

`PlaceOrderAction` takes locks in a fixed order — coupon row, then variant
rows sorted by `id`, then the order, then the payment — inside
`DB::transaction(..., 3)`. Two racing checkouts for the last unit
serialise rather than deadlock; the loser sees `insufficient_stock` /
`cart_has_issues` and the transaction leaves nothing behind. The real race
is exercised by `ConcurrencyTest`, which spawns two PHP processes against
the shared `shop_testing` schema (set `CHECKOUT_CONCURRENCY=1`).

### Idempotency

`(user_id, idempotency_key)` is unique on `orders`. A retry carrying the
same `request_hash` (address + shipping + coupon + expected_total + note)
returns the original order `200` + `Idempotent-Replayed: true`; a different
payload under the same key is `422 idempotency_key_reused`. The unique
index is the real dedup — the pre-check exists so a replay can answer
without writing. `expected_total` is a client-sent guard: the server
recomputes `grand_total` under locks and refuses on mismatch, so a price
that moved between summary and submit is a new confirmation, never a
surprise charge.

### Payments

`PaymentGatewayInterface` (`code`/`initiate`/`verify`/`refund`) resolved by
`PaymentGatewayManager`. The callback
`GET|POST /payments/{gateway}/callback` is the one write in the API with
**no auth** — the bank redirects the customer's browser cross-site, so
there is no session; authenticity is `verify()` asking the provider. It is
idempotent: terminal payments are no-ops, amount mismatches are failures
plus a critical log, a late success on a cancelled order re-reserves and
commits or flags `requires_refund`. The mock gateway refuses to resolve in
`APP_ENV=production` even if its `enabled` flag is left on.

### The expiry sweep

`orders:expire-unpaid` runs every minute (`routes/console.php`,
`withoutOverlapping`). It cancels `pending`/`awaiting_payment` orders past
`expires_at` through `CancelOrderAction` with reason `expired`, releasing
stock and coupon, and fires `OrderExpired`. A status flip between the
chunked query and the per-order lock is skipped, not fatal.

## Notification & email pipeline (Phase 10)

Events (`OrderPlaced`, `OrderPaid`, `PaymentFailed`, `OrderCancelled`,
`OrderExpired`, `OrderShipped`, `OrderDelivered` — all
`ShouldDispatchAfterCommit`, ids only) → queued listeners → Laravel
Notifications on `database` + `mail` channels.

```
Event (after commit)
  → Send*Notification listener (ShouldQueue, tries 3, backoff 60/300/900)
    → checks shop.notifications.enabled
    → user->notify(Order*Notification)
      → via(): mail only if user has an email;
              database only when dedupe_key is fresh
      → toArray() → bell entry (title, body, RELATIVE url, order_number)
      → toMail()  → Blade emails.order-*, LTR English, plain-text alt
```

The `dedupe_key` (`order.paid:{id}`, `payment.failed:{id}`) is stored in
each notification's `data`; `via()` skips the `database` channel when that
key already exists for the user. Email is **at-least-once** — a retry after
a mail failure may resend the mail, which is fine; a retry must never
duplicate the bell entry. Failures are logged to the `shop` channel and
land in `failed_jobs`; they never bubble into the order/payment flow — a
mail outage cannot change an order's state.

`shipments` is read-only in Phase 10 — `carrier`, `tracking_code`,
`shipped_at`, `delivered_at`. Admin fulfilment writes arrive in Phase 12.

## Invoice approach & limitations

`/orders/{number}/invoice` returns the order's own snapshots plus the
`seller` config — a **printable document**, not a tax filing artifact.
`invoice_number` is deterministic (`INV-{number}`); the payment's
`masked_reference` is the last 4 of the callback `reference`, never the
full token. Automated tax-authority submission and PDF generation are out of scope for this document endpoint.

## Moderation workflow & states (Phase 11)

Reviews and questions share the same three-state machine — `pending`,
`approved`, `rejected` — enforced by `ReviewStatus`/`QuestionStatus`.
Transitions are validated against `allowedTransitions()` before any write
touches the row: `pending → approved|rejected`, `approved → rejected`,
`rejected → approved`. Moderation is idempotent on re-approval: approving
an already-approved review is a 200 no-op, not a duplicate notification
or audit row. Every transition writes an `audit_logs` row through
`AuditLogger::record` with the old state, the reason code, and the
moderator's id — the internal `moderation_note` stays there and never
reaches the customer.

`AuditLogger` is a small service, not a class per action — Phase 12's
admin tooling reuses it the same way.

## Review eligibility rules

`ReviewEligibilityService::check` answers four questions in order: is the
caller signed in, is the product live, has the caller already reviewed it,
and — when `require_purchase` is on — does the caller have an order item
for this product in an eligible status. Purchase evidence is the order
item's `product_id` (any variant counts, because the review is about the
product, not the SKU); `eligible_order_statuses` in `shop.reviews` is the
set of statuses that count as "bought". With `require_purchase` off any
authenticated user may review but `is_verified_purchase` is false.

## Image upload pipeline & threat model

`ReviewImageProcessor` validates content, not the filename. Each file is
checked by `getimagesize` (not the client-declared MIME) for type, then
its declared dimensions are read BEFORE decoding so a decompression bomb
never asks GD for a 25-megapixel buffer it never gets. Files are re-encoded
through GD — WebP when available, else JPEG, quality 85 — which strips
EXIF, GPS, and any embedded payload; resized to `image_max_side` plus a
`thumb_side` thumbnail; and stored on the `public` disk under
`reviews/{yyyy}/{mm}/{uuid}.{ext}` with random server-side names. The
batch is all-or-nothing: one bad file deletes every file written for the
same review before the error propagates. Errors are per-image
(`images.N`) and logged to the `shop` channel with the reason code only —
no file contents or PII.

## Aggregate refresh

`ProductAggregateService` now computes `rating_avg` (×10, round-half-up,
null when no approved reviews) and `rating_count` from APPROVED reviews
only, replacing the Phase 5 zero default. It runs on every review state
change — submit with `auto_approve`, approve, reject, edit (which always
drops the review back to pending), and delete — so the product page's
`rating_summary` and the review section's `meta.summary` always show the
same numbers. `ReviewSummaryService` is cached against the catalog cache
version, so a review's approval invalidates the same key the catalogue
already uses.

## Permissions map

`permissions` + `permission_user` is the small RBAC the spec's
permission-gated endpoints need: `reviews.moderate`, `questions.moderate`,
`questions.answer`. `hasPermission()` answers it; `role` middleware is
the coarse "what kind of user", `permission` is the fine-grained "what
may they do". Admin passes every check; Support gets all three; the
Product Manager role gets `questions.answer` only; Customer gets none.
`ReviewPermissionsSeeder` seeds them idempotently and is also called
from `DatabaseSeeder`.

## Privacy decisions

Public output never exposes: the author's `user_id`, email, phone, full
name, moderation notes, moderator identity, or order ids. The
`display_name` is first name + last initial ("Alex M."), or "Customer"
when the name is empty — `PublicName` is the one place formatting
happens. On a rejected review the customer sees the reason LABEL from
`ModerationReason`, never the `moderation_note` the moderator wrote for
themselves. Staff answers on questions are never attributed — the public
shape says `answered_by: "store"`, so a support agent's identity stays
internal.

## Logging

`LOG_CHANNEL=stack`, `LOG_STACK=single`, `LOG_LEVEL=debug` locally. A
dedicated `shop` channel (`storage/logs/shop.log`) carries payment
anomalies — amount mismatches and late successes needing refund — so they
can be routed to alerting separately from the main log. Never log passwords, tokens, session ids, `Authorization` headers, gateway keys, or full request bodies of auth/checkout/payment endpoints. Laravel's default exception logging already omits credentials; anything added must keep that property. Use `$request->except([...])` or log the field names, never the values.

## Testing

Pest. `tests/Pest.php` binds `Tests\TestCase` to `Feature`; `Unit` stays on plain PHPUnit and does not boot the app.

`RefreshDatabase` is **opt-in per file** (`uses(RefreshDatabase::class)`), not global — the health endpoint needs no database.

Tests run against a dedicated `shop_testing` MySQL schema configured in `phpunit.xml`. `tests/TestCase.php` refuses to run if the connection is not `mysql`/`shop_testing`, so a misconfigured `.env` cannot wipe the development database. MySQL (not SQLite) because later phases depend on InnoDB row locks, generated columns, and `utf8mb4` collation behaviour that SQLite does not reproduce.

The suite must be able to run without a database for the parts that do not need one.

**One test process at a time.** `RefreshDatabase` calls `migrate:fresh` once per process, on the first test that needs the database, which drops and recreates every table in `shop_testing`. Two suites running at once — two terminals, or a CI job and a local run — therefore destroy each other's schema mid-test and produce "Base table or view not found" failures that look like real bugs. Run them sequentially, or use `php artisan test --parallel`, which gives each process its own schema (`shop_testing_test_1`, `_test_2`, …).

**CSRF is not exercised over HTTP.** `ValidateCsrfToken` short-circuits while the app is running under PHPUnit (`runningUnitTests()`), so no test can reach a token mismatch by making a request — which is why the auth tests pass without sending `X-XSRF-TOKEN`. `StatefulSessionTest` drives the exception handler directly to pin what a real mismatch returns (`419`, `HTTP_ERROR`). Keep that in mind before trusting a green suite as evidence that CSRF works end to end.

### The catalog tests

| File | What it pins down |
|------|-------------------|
| `Feature/DatabaseCatalogSchemaTest.php` | The schema itself, read back from `information_schema`: engine, collation, integer money, every unique constraint, every `on delete` rule, which tables soft-delete, the 64-character index-name cap, the documented indexes, and that no two indexes cover the same column list |
| `Feature/Admin/Catalog/AdminAuthorizationTest.php` | That **every** catalog write lives under `/admin`, and that a guest gets `401` and a customer `403` on all of them — with nothing written. It walks the router rather than listing URLs, so a new write endpoint outside the group fails the suite |
| `Feature/Admin/Catalog/AdminCategoryCrudTest.php` | Slug derivation, self-parenting and cycle refusal, partial updates, delete refused with children or products |
| `Feature/Admin/Catalog/AdminBrandCrudTest.php` | Slug derivation, `website_url` scheme validation, `logo_path` never settable from a payload, and that deleting a brand leaves its products alive and brandless |
| `Feature/Admin/Catalog/AdminProductCrudTest.php` | Creation with nested variants in one transaction, the one-default-variant invariant, SKU uniqueness including soft-deleted rows, invalid category/brand/attribute references, and that a product-level `price_cents` is ignored because there is no such column |
| `Feature/Admin/Catalog/AdminProductVariantTest.php` | The default-variant handover, SKU and barcode uniqueness, invalid attribute combinations, the `compare_price_cents` fallback to the stored price, and that a deactivated variant drops out of the advertised price range |
| `Feature/Admin/Catalog/AdminProductImageTest.php` | Upload security: the client's filename and path are discarded, a script wearing `.jpg` and an SVG are refused, the size ceiling, that `path`/`disk`/`mime` are absent from the response, and that a file still referenced by another row is not deleted |
| `Feature/Admin/Catalog/AdminAttributeCrudTest.php` | The dictionary: scoped uniqueness of values per attribute, `type` changes refused while an attribute is in use, and deletes refused while a value is attached |
| `Feature/Catalog/CategoryTest.php` | The public tree: active-only, nesting, sibling order, a parent's own state hiding its children, `404` for an inactive or soft-deleted category, and the cycle refusals |
| `Feature/Catalog/BrandTest.php` | The public brand list and detail, pagination, the page-size ceiling, and `404` for an inactive brand |
| `Feature/Catalog/ProductListingTest.php` | Published-only, the pagination block, category/brand/featured/price filters, search by name and by SKU, the sort whitelist, and that a page costs a fixed number of queries |
| `Feature/Catalog/ProductDetailTest.php` | The full detail payload: relationships, active-variant pricing, the default variant first, descriptive specs separated from variant axes, a reachable image URL with no filesystem path, and that the page runs no query per relation |

The image tests run against `Storage::fake('public', …)`, so nothing is written to `storage/app/public` and the assertions are about what the API did rather than about what this machine happens to have on disk. A faked disk is also why the suite cannot tell you whether `public/storage` exists — that is an environment step, not a test.

### Helpers in `tests/TestCase.php`

| Helper | Use it when |
|--------|-------------|
| `spa()` | Always, on any auth endpoint **and on any `/api/v1/admin/*` write**. It sets the `Origin` header, which is what makes the request stateful. Without it the auth endpoints answer `400` and protected ones `401` |
| `forgetGuards()` | **Between two requests whenever the change of state is what the test is about** |
| `customer()` | You need a user whose password the test knows |
| `signIn($user)` | Signing in through the real login endpoint rather than by hand |
| `requestResetToken($user)` | You need the plaintext token from the mailed link (requires `Notification::fake()`) |
| `cookieNames($response)` | Asserting on cookies — `TestResponse` has sugar for one cookie, not for "which cookies exist" |

`forgetGuards()` deserves the emphasis. The test client keeps **one application instance for a whole test**, and guards are singletons inside it: `RequestGuard` caches the user it resolved, and `SessionGuard` caches both the user and the fact that it was logged out. A real request boots an empty container instead. So without it, a guard left over from an earlier request keeps answering `200` for a user who is genuinely signed out — the test passes, the assertion proves nothing, and there is no hint that anything is wrong. It calls `AuthManager::forgetGuards()` and deliberately leaves the session alone, because the session stands in for the session cookie the browser would send back.

The client also keeps **no cookie jar**: a JSON request carries no cookies unless `withCredentials()` is set, and continuity across two requests in a test comes from the surviving session object rather than from a cookie. A test that replays a cookie by hand needs `withCredentials()->disableCookieEncryption()->withCookie(...)`. `LogoutTest` is the worked example.

### Commands

```bash
php artisan test                       # the whole suite
php artisan test --filter=LoginTest    # one file
vendor/bin/pint                        # format
vendor/bin/pint --test                 # check only (what CI runs)
php artisan route:list --path=api/v1   # the public surface
php artisan route:list --path=api/v1/admin  # every catalog write
php artisan migrate:status             # what has run
```

There is no PHPStan/Psalm in this project; `pint --test` plus the suite is the gate.

## Code style

Pint on PHP. No business logic in `routes/api.php`. There is no ESLint or Prettier in the backend, and no PHPStan/Psalm static analysis in this phase.

## Security architecture (Phase 14)

The backend implements defense-in-depth across the entire HTTP and persistence lifecycle:

1. **Strict Route Inventory & Authorization**:
   - Every route under `/api/*` is categorized as public (allowlist) or strictly guarded by `auth:sanctum`.
   - Admin routes `/api/v1/admin/*` require triple-layer gating: `auth:sanctum` + `active` (rejects deactivated staff) + specific Spatie permission middleware (`permission:blog.manage`, `permission:dashboard.view`, etc.).
   - Zero IDOR vulnerability: all user-scoped data (orders, addresses, cart items, notifications, reviews, comments) is scoped to the authenticated user ID (`where('user_id', $user->id)`). Missing foreign entities return `404 Not Found` rather than `403` to prevent entity ID harvesting.

2. **Authentication Hardening**:
   - Equalized bcrypt verification: nonexistent user login attempts execute a dummy password hash verification to neutralize username enumeration via timing analysis.
   - Progressive lockout: 10 failed login attempts within 15 minutes trigger a `429 Too Many Requests` response with `Retry-After`.
   - Session fixation protection: `session()->regenerate()` is invoked upon credential verification.
   - Token & session revocation: password changes or resets immediately revoke all active Sanctum tokens and invalidate other sessions.

3. **HTTP Headers & Content Security Policy (CSP)**:
   - `SecurityHeaders` middleware attaches `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Permissions-Policy`.
   - `Cross-Origin-Resource-Policy: same-site` is attached exclusively to JSON API responses (never to static image assets).
   - CSP is configurable via `config/security.php` (`mode = report-only|enforce`) with a lightweight violation reporting endpoint `POST /api/v1/csp-report`.
   - `NoStoreForPrivate` middleware enforces `Cache-Control: no-store, private` across all private user route groups.

4. **Input Sanitization & Injection Prevention**:
   - `Model::shouldBeStrict(! app()->isProduction())` prevents lazy-loading N+1 queries and silently discarded mass-assignment attributes.
   - All UGC inputs (reviews, questions, comments) pass through `UserTextSanitizer` and `TextNormalizer` to strip HTML tags and script vectors prior to persistence.
   - Sort parameters are validated against strict whitelists before reaching the query builder.

5. **Log Redaction & Operational Telemetry**:
   - `LogRedactor` Monolog processor redacts `password`, `token`, `secret`, `authorization`, `cookie`, `card`, and `cvv` from all log channels.
   - Request IDs (`X-Request-Id`) are generated as UUIDs, attached to responses, and injected into the logging context.
   - Dedicated `security` log channel records critical auth events (logins, password mutations, token revocations, and rate limit triggers).

---

## Performance architecture (Phase 14)

1. **Query Optimization & Budgets**:
   - All critical read paths (listing, facets, detail, cart, checkout summary, orders, blog) have strict query-count budgets enforced in `tests/Feature/Performance/QueryBudgetTest.php`.
   - Relationships are eager-loaded with selective column projection (`->select(...)`).
   - Composite database indexes follow leftmost-prefix rules for high-frequency filtering and sorting.

2. **HTTP Caching & Conditional Requests**:
   - `HttpCacheHeaders` computes SHA-1 ETags for public catalog responses and emits `Cache-Control: public, max-age=60, stale-while-revalidate=300`.
   - Conditional requests with matching `If-None-Match` short-circuit early with `304 Not Modified`.

3. **Cache Stampede Protection**:
   - `CacheVersion::remember` leverages atomic locking (`Cache::lock`) to prevent cache stampedes / dog-piling when cache entries expire under heavy concurrent load.

4. **Pessimistic Concurrency & Stock Locks**:
   - Critical checkout stock reservations and cancellations execute under database transactions with `lockForUpdate()`, verified under real multi-process concurrency (`ConcurrencyTest.php`).

