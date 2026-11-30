# API overview

Base path: **`/api/v1`**

All JSON endpoints use one envelope. Do not return raw Eloquent models or a different shape per controller.

**Current phase: 4 (product catalog, categories and brands) is complete.** The health endpoint, the seven `/api/v1/auth` endpoints, the six public catalog endpoints and the twenty-one admin catalog endpoints exist. Everything else on this page is a contract we have committed to, not something you can call yet.

## Endpoints

### Implemented (Phase 2 — health)

| Method | URI | Auth | Purpose |
|--------|-----|------|---------|
| `GET` | `/api/v1/health` | none | Liveness probe. Proves the API is reachable and the envelope is wired. |

Response:

```json
{
  "success": true,
  "data": { "status": "ok" },
  "meta": {},
  "errors": []
}
```

`data.status` is always `"ok"`. The endpoint touches no database and no cache, so a 200 means "the application answered", not "every dependency is healthy". A deeper readiness check (DB, queue) is added when there is something to check.

The framework's own `GET /up` also exists. It returns an empty HTML 200 and is for infrastructure, not for the SPA.

### Implemented (Phase 3 — authentication)

| Method | URI | Auth | Purpose |
|--------|-----|------|---------|
| `POST` | `/api/v1/auth/register` | guest | Create a customer account, signed in immediately |
| `POST` | `/api/v1/auth/login` | guest | Start a session |
| `POST` | `/api/v1/auth/forgot-password` | guest | Mail a reset link to the SPA |
| `POST` | `/api/v1/auth/reset-password` | guest | Spend a reset token |
| `POST` | `/api/v1/auth/logout` | session | End the session it was called from |
| `GET` | `/api/v1/auth/me` | session | The signed-in user |
| `PUT` | `/api/v1/auth/password` | session | Change the password |

These are **session** endpoints, not token endpoints. They carry the session cookie, so they are only reachable from an origin listed in `SANCTUM_STATEFUL_DOMAINS`; see the CSRF handshake below. `register` and `login` answer `400 BAD_REQUEST` to a request that arrives with no session at all, instead of quietly creating one for an unknown client.

There is no email-verification endpoint. `email_verified_at` exists on `users` and is returned as `null`; verification needs real mail delivery, which is not configured yet (see *Password-reset mail* under Configuration).

#### The user object

`register`, `login` and `me` return the same shape, and it is the exact key set — a new column on `users` stays private until `UserResource` is changed on purpose:

```json
{
  "id": 1,
  "name": "Sara Ahmadi",
  "email": "sara@example.com",
  "role": "customer",
  "email_verified_at": null,
  "created_at": "2026-10-14T08:12:33.000000Z",
  "updated_at": "2026-10-14T08:12:33.000000Z"
}
```

`role` is one of `customer`, `admin`, `support`. It is returned because the SPA renders a different UI per role. It is **never accepted as input**: `role` is not in `User::$fillable`, `RegisterRequest` has no rule for it, and registration assigns `customer` server-side. A payload that smuggles `role`, `is_admin`, or `email_verified_at` is ignored, not honoured.

#### POST /api/v1/auth/register

```json
{ "name": "Sara Ahmadi", "email": "sara@example.com",
  "password": "correct-horse-1", "password_confirmation": "correct-horse-1" }
```

`201 Created` with `data` = the user object, and the session cookie set — the SPA is signed in as soon as registration succeeds and does not need to call `login`.

Rules: `name` 2–255; `email` valid and unique (the column is `utf8mb4_unicode_ci`, so uniqueness is case-insensitive); `password` confirmed and at least 8 characters. `422` carries one `errors[]` entry per broken rule, all with `code: "VALIDATION_ERROR"`:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [
    { "code": "VALIDATION_ERROR", "message": "The email has already been taken.", "field": "email" }
  ] }
```

#### POST /api/v1/auth/login

```json
{ "email": "sara@example.com", "password": "correct-horse-1", "remember": false }
```

`remember` is optional and maps to the framework's remember-me cookie (`remember_web_*`, `SessionGuard::$rememberDuration` — 576000 minutes). `200 OK` with `data` = the user object.

Wrong password and unknown address answer **identically**, so the endpoint cannot be used to find out which addresses are registered:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [
    { "code": "VALIDATION_ERROR",
      "message": "These credentials do not match our records.", "field": "email" }
  ] }
```

The status is `422`, matching every other rejected input on this API. After **5 failed attempts for the same email + IP within a minute**, the pair is locked out and login answers `429` with `code: "TOO_MANY_REQUESTS"`, `field: null`, and a `Retry-After` header. A successful attempt clears the counter. The lockout is per email, so an attacker rotating IPs gains little, and it never counts a successful login — a user signing in normally cannot lock themselves out.

#### POST /api/v1/auth/forgot-password

```json
{ "email": "sara@example.com" }
```

Always `200` with the same body, whatever happened behind it — whether the address exists, whether the broker's 60-second per-address throttle refused to send again, and whether the mailer is configured at all:

```json
{ "success": true, "data": { "message": "If an account exists for that email address, a password reset link has been sent." }, "meta": {}, "errors": [] }
```

Any variation here would turn the endpoint into an account-existence oracle, so there is deliberately none. The only signal is the mail the account owner receives.

The message contains a link to the **SPA**, not to an API route, because the API has no reset page:

```
http://localhost:5173/reset-password?token=<64 characters>&email=sara@example.com
```

That URL is built from `FRONTEND_URL` and registered in `AppServiceProvider`. The token is stored hashed, expires after 60 minutes, and is deleted when spent.

#### POST /api/v1/auth/reset-password

```json
{ "token": "<from the emailed link>", "email": "sara@example.com",
  "password": "brand-new-pass-1", "password_confirmation": "brand-new-pass-1" }
```

`200` on success:

```json
{ "success": true, "data": { "message": "Your password has been reset. You can now sign in." }, "meta": {}, "errors": [] }
```

The endpoint does **not** sign the user in. Completing a reset and starting a session are separate decisions, and a shared computer should not be left with a live session.

An unknown token, a token for another address, an expired token, and an address that does not exist all answer the same `422`:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [
    { "code": "VALIDATION_ERROR",
      "message": "This password reset token is invalid or has expired.", "field": "email" }
  ] }
```

A token is one-shot: spending it deletes it, so replaying it gives the error above. Resetting the password also signs every other device out — see *Session invalidation* below.

#### POST /api/v1/auth/logout

No body. `200` with `data: null`:

```json
{ "success": true, "data": null, "meta": {}, "errors": [] }
```

`204` is not used: the envelope is mandatory on every response.

The session is invalidated and the CSRF token rotates, so **the SPA must re-fetch `GET /sanctum/csrf-cookie` before its next state-changing request**. A remember-me cookie is expired too, so "stay signed in" does not outlive a logout on a shared machine. Calling it as a guest answers `401`.

#### GET /api/v1/auth/me

`200` with `data` = the user object. The SPA calls this once on boot to find out whether the session cookie is still good and which role to render for. A guest gets `401`:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [ { "code": "UNAUTHENTICATED", "message": "Authentication is required.", "field": null } ] }
```

#### PUT /api/v1/auth/password

```json
{ "current_password": "correct-horse-1", "password": "brand-new-pass-1", "password_confirmation": "brand-new-pass-1" }
```

`200` on success:

```json
{ "success": true, "data": { "message": "Your password has been changed." }, "meta": {}, "errors": [] }
```

The current password is required — a stolen session alone cannot take the account over — and the new password must differ from it. A wrong `current_password` answers the framework's `422`:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [
    { "code": "VALIDATION_ERROR", "message": "The password is incorrect.", "field": "current_password" }
  ] }
```

#### Session invalidation

The device that changes or resets the password **stays signed in**; every other device holding a session for that account is refused on its next request and gets `401 UNAUTHENTICATED`. This is Sanctum's `AuthenticateSession` middleware, which stores a hash of the password hash in each session and compares it on every request — it is not application code, and it is covered by tests.

#### Roles and authorization

Every protected route is enforced on the API; React route guards are UX only. `role:admin` (or `role:admin,support`) is available as a middleware alias for later phases, answers `401` for a guest and `403 FORBIDDEN` for a signed-in user without the role:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [ { "code": "FORBIDDEN", "message": "You are not allowed to perform this action.", "field": null } ] }
```

Phase 3 shipped no admin route. Phase 4 added the catalog's under `/api/v1/admin/*`, all behind `role:admin`; the rest of the admin surface joins them in the admin phase. There is still **no** role-management endpoint: a role cannot be changed over the API at all, by anyone. See [ADR-010](../decisions/ADR-010-role-model.md).

### Implemented (Phase 4 — public catalog)

| Method | URI | Auth | Purpose |
|--------|-----|------|---------|
| `GET` | `/api/v1/categories` | none | The active category tree, nested |
| `GET` | `/api/v1/categories/{slug}` | none | One active category with its active children |
| `GET` | `/api/v1/brands` | none | Active brands, paginated |
| `GET` | `/api/v1/brands/{slug}` | none | One active brand |
| `GET` | `/api/v1/products` | none | Published products, filtered, sorted, paginated |
| `GET` | `/api/v1/products/{slug}` | none | One published product with its variants and images |

Detail routes take the **slug**, not the id: a catalog is addressed the way people share it, and it means an unpublished record's numeric id tells a stranger nothing.

**Unpublished and inactive records answer `404`, not `403`.** A draft product, an archived product, an inactive category and a nonexistent slug are indistinguishable from outside. Anything else would let a stranger enumerate a competitor's unpublished catalog by watching which slugs change status code.

#### GET /api/v1/products

| Query param | Type | Default | Meaning |
|-------------|------|---------|---------|
| `page` | int ≥ 1 | `1` | Page number |
| `per_page` | int 1–100 | `24` | Page size. Above 100 is a `422`, not a silent clamp, so a hand-typed URL is told why |
| `sort` | enum | `newest` | `newest`, `oldest`, `name`, `name_desc`, `price`, `price_desc`, `featured` |
| `category` | slug | — | Products in that **active** category **or any active descendant** |
| `brand` | slug | — | Products of that **active** brand |
| `search` | string 2–100 | — | Keyword over product name, short description, and variant SKU |
| `featured` | boolean | — | Only featured (`true`) or only non-featured (`false`) |
| `min_price_cents` | int ≥ 0 | — | At least one active variant priced at or above this |
| `max_price_cents` | int ≥ 0 | — | At least one active variant priced at or below this |

Every value is validated. An unknown `sort`, a nonexistent category or brand slug, a `per_page` of `5000`, a one-character `search`, and a `max_price_cents` below `min_price_cents` each answer `422` with the offending field named — the sort key is only ever used as a key into `config/catalog.php`, never interpolated into an `ORDER BY`.

`data` is an array of products. In the listing each product carries its brand, its categories and its price range; `variants`, `images` and `attributes` are absent by design — a page of 24 products does not ship every variant of every one of them. Fetch the detail route for those. `meta` carries the pagination:

```json
{
  "success": true,
  "data": [
    {
      "id": 12,
      "name": "Galaxy S24",
      "slug": "galaxy-s24",
      "short_description": "6.2-inch flagship",
      "description": "…",
      "status": "active",
      "is_featured": true,
      "min_price_cents": 79900,
      "max_price_cents": 89900,
      "brand": { "id": 3, "name": "Samsung", "slug": "samsung", "logo_path": null, "…": "…" },
      "categories": [ { "id": 7, "name": "Mobile phones", "slug": "mobile-phones", "…": "…" } ],
      "created_at": "2026-10-14T09:00:00.000000Z",
      "updated_at": "2026-10-14T09:00:00.000000Z"
    }
  ],
  "meta": { "current_page": 1, "per_page": 24, "total": 137, "last_page": 6 },
  "errors": []
}
```

`min_price_cents` and `max_price_cents` are derived in SQL from the product's **active** variants, so they reflect what can actually be bought — deactivating the cheapest variant raises the advertised floor. Both are `null` for a product whose variants are all inactive.

#### GET /api/v1/products/{slug}

`200` with one product, and everything the listing left out: `variants` (each with its SKU, price, `is_default` flag and attribute values), `images` (with the URL the configured disk serves), `attributes` (the declared axes with their possible values) and `descriptive_values` (the specs). Variants come back with the default first.

```json
{
  "success": true,
  "data": {
    "id": 12,
    "name": "Galaxy S24",
    "slug": "galaxy-s24",
    "status": "active",
    "is_featured": true,
    "min_price_cents": 79900,
    "max_price_cents": 89900,
    "brand": { "…": "…" },
    "categories": [ { "…": "…" } ],
    "variants": [
      {
        "id": 40, "product_id": 12, "sku": "GS24-256", "barcode": null,
        "name": "256 GB / Black", "price_cents": 89900, "compare_price_cents": null,
        "is_default": false, "is_active": true,
        "attribute_values": [
          { "id": 3, "attribute_id": 1, "value": "256 GB", "slug": "256-gb", "sort_order": 0,
            "attribute": { "id": 1, "name": "Storage", "slug": "storage", "type": "variant", "unit": "GB", "…": "…" },
            "created_at": "…", "updated_at": "…" }
        ],
        "images": [], "created_at": "…", "updated_at": "…"
      }
    ],
    "images": [
      { "id": 9, "product_id": 12, "variant_id": null, "url": "http://localhost:8000/storage/catalog/products/12/01jf….jpg",
        "alt_text": "Front view", "mime": "image/jpeg", "width": 1200, "height": 900, "size_bytes": 184320,
        "position": 1, "is_primary": true, "created_at": "…", "updated_at": "…" }
    ],
    "attributes": [ { "id": 1, "name": "Storage", "type": "variant", "values": [ "…" ] } ],
    "descriptive_values": [ { "id": 22, "value": "Cotton", "attribute": { "name": "Material", "…": "…" } } ],
    "created_at": "…", "updated_at": "…"
  },
  "meta": {},
  "errors": []
}
```

An image is identified by a **`url`, never a `path`**: the response does not carry the storage key, the disk name, or anything resembling a server location. `url` is `null` when the configured disk has no public URL, rather than a plausible link that 404s.

#### GET /api/v1/categories

`200` with `data` = the whole active tree, nested through `children`, every level ordered by `sort_order` then `name`. It is **not paginated**: the tree is small and human-curated, and a page of a tree is not a thing a storefront can render.

```json
{
  "success": true,
  "data": [
    { "id": 1, "parent_id": null, "name": "Digital", "slug": "digital", "description": null,
      "is_active": true, "sort_order": 0,
      "children": [
        { "id": 2, "parent_id": 1, "name": "Mobile phones", "slug": "mobile-phones",
          "is_active": true, "sort_order": 0, "children": [], "…": "…" }
      ],
      "created_at": "…", "updated_at": "…" }
  ],
  "meta": { "total": 2 },
  "errors": []
}
```

`meta.total` is the number of **nodes served**, not the number of root rows — the tree above reports 2, not 1. `GET /api/v1/categories/{slug}` returns one node with only its direct children loaded.

#### GET /api/v1/brands

`200` with `data` = a page of active brands, ordered by `sort_order` then `name`. Accepts `page` and `per_page` (same bounds as the product listing) and nothing else; `meta` carries the same four pagination keys.

### Implemented (Phase 4 — admin catalog)

Every catalog write in this phase is here. All twenty-one routes sit behind `auth:sanctum` **and** `role:admin`, and the `/admin` prefix is what keeps admin operations off the public surface: there is no route anywhere outside this group that creates, updates, publishes or deletes a catalog record.

| Method | URI | Purpose |
|--------|-----|---------|
| `POST` | `/api/v1/admin/categories` | Create a category |
| `PUT\|PATCH` | `/api/v1/admin/categories/{category}` | Update one (rename, re-parent, activate, reorder) |
| `DELETE` | `/api/v1/admin/categories/{category}` | Soft-delete one. Refused while it has children or products |
| `POST` | `/api/v1/admin/brands` | Create a brand |
| `PUT\|PATCH` | `/api/v1/admin/brands/{brand}` | Update one |
| `DELETE` | `/api/v1/admin/brands/{brand}` | Soft-delete one. Its products survive, brandless |
| `POST` | `/api/v1/admin/attributes` | Create an attribute definition |
| `PUT\|PATCH` | `/api/v1/admin/attributes/{attribute}` | Update one. A `type` change is refused while it is in use |
| `DELETE` | `/api/v1/admin/attributes/{attribute}` | Delete one and its unused values |
| `POST` | `/api/v1/admin/attributes/{attribute}/values` | Add an allowed value |
| `PUT\|PATCH` | `/api/v1/admin/attributes/{attribute}/values/{value}` | Rename or reorder one |
| `DELETE` | `/api/v1/admin/attributes/{attribute}/values/{value}` | Delete one. Refused while a variant or product uses it |
| `POST` | `/api/v1/admin/products` | Create a product **with its variants** in one transaction |
| `PUT\|PATCH` | `/api/v1/admin/products/{product}` | Update the product. Variants are **not** touched here |
| `DELETE` | `/api/v1/admin/products/{product}` | Soft-delete the product |
| `POST` | `/api/v1/admin/products/{product}/variants` | Add a variant |
| `PUT\|PATCH` | `/api/v1/admin/products/{product}/variants/{variant}` | Update a variant (SKU, prices, values, flags) |
| `DELETE` | `/api/v1/admin/products/{product}/variants/{variant}` | Soft-delete one. Refused for the last variant |
| `POST` | `/api/v1/admin/products/{product}/images` | Upload an image (`multipart/form-data`) |
| `PUT\|PATCH` | `/api/v1/admin/products/{product}/images/{image}` | Update alt text, position, primary flag — metadata only |
| `DELETE` | `/api/v1/admin/products/{product}/images/{image}` | Soft-delete the row, and the file when nothing else points at it |

Rules that apply to all of them:

- **A customer can never write the catalog.** A guest gets `401`, a signed-in `customer` gets `403`, and every write is enumerated in `AdminAuthorizationTest` so a new endpoint cannot be added outside the group without failing the suite.
- **Nested routes are scoped.** `scopeBindings()` resolves `{variant}`, `{image}` and `{value}` against the parent in the URL, so `/admin/products/7/variants/99` cannot edit another product's variant — it answers `404`.
- **`PUT` and `PATCH` are the same handler and the same rules.** Both are partial: a `PATCH` that omits `name` leaves it alone. There is no "full replace" mode to get wrong.
- **Deletes answer `200` with `data: null`**, never `204`.
- **Products are created with their variants.** `variants` is required and must contain at least one entry, because a product with no variant is a product nobody can buy. Two variants claiming the same new SKU in one payload is caught by the unique index and rolls the whole transaction back — a `422`, with nothing left behind.
- **Slugs are derived from the name** when not supplied, stay put on rename, and stay reserved after a soft delete.
- **The client never states a price, a path, or an image's location.** A `price_cents` sent at the product level is ignored (there is no such column); a `path`, `disk` or `mime` sent to an image endpoint is dropped (they are not in the rules).

See `docs/architecture/commerce.md` for the catalog model and [ADR-011](../decisions/ADR-011-catalog-attribute-model.md) for why attributes are shaped the way they are.

### Planned (not implemented)

Nothing below is callable yet. Listed so the versioning and ownership model is fixed before the code lands.

| Prefix | Phase | Audience |
|--------|-------|----------|
| `/api/v1/cart` | 8 | Guest or user |
| `/api/v1/wishlist` | 8 | Guest or user |
| `/api/v1/compare` | 8 | Guest or user |
| `/api/v1/checkout`, `/api/v1/orders`, `/api/v1/payments` | 9 | User + auth-free gateway callback |
| `/api/v1/reviews` | 11 | Mixed |
| `/api/v1/questions` | 11 | Mixed |
| `/api/v1/account` | 10 | Owner |
| `/api/v1/admin/*` (orders, users, inventory) | 12 | `admin` / permission |

| Not planned | Why |
|-------------|-----|
| `/api/v1/search` | Search is `?search=` on the product listing, not a separate endpoint. A second way to search would be a second thing to keep consistent, and this phase's search is a plain `LIKE` over three columns — see *Known limitations* |

`/api/v1/products`, `/api/v1/categories` and `/api/v1/brands` were sketched here for Phase 5 and landed in Phase 4 instead. The `/api/v1/admin/*` prefix now holds the catalog writes; orders, users and inventory admin routes join them there.

There is deliberately no unversioned business endpoint. Anything that returns commerce data lives under `/api/v1`.

## Response envelope

### Success

```json
{
  "success": true,
  "data": {},
  "meta": {},
  "errors": []
}
```

`data` may be an object, an array, or `null`. `meta` is always a JSON **object** (`{}` when empty), never `[]`. Pagination lives in `meta` (`current_page`, `per_page`, `total`, `last_page`). `errors` is always an empty array on success.

#### Pagination

`GET /api/v1/products` and `GET /api/v1/brands` are paginated server-side. There is no "return everything" mode and no cursor: page-based pagination is what the storefront's numbered links need, and it is one implementation rather than two.

```json
"meta": { "current_page": 2, "per_page": 24, "total": 137, "last_page": 6 }
```

- `per_page` defaults to `config('catalog.pagination.default_per_page')` (24) and is capped at `max_per_page` (100). A larger value is a `422` naming the field, so a hand-typed URL is told why rather than quietly served a different page size. The Action clamps as well, so a caller that reaches it without going through the request still cannot ask for the whole table.
- A `page` beyond `last_page` returns an empty `data` array with correct `meta`, which is what a paginator is supposed to do.
- **Sorting is total.** Every product sort is followed by `products.id DESC`, so products sharing a name or a price keep a stable order across pages instead of drifting between requests — an unordered paginated query can repeat or skip rows.
- `GET /api/v1/categories` is deliberately **not** paginated; see above.

#### Booleans from a form-encoded client

A `multipart/form-data` or `application/x-www-form-urlencoded` request sends `is_active=false` as the **string** `"false"`, and `(bool) "false"` is `true` in PHP. Every catalog write request therefore normalises boolean fields — `is_active`, `is_featured`, `is_filterable`, `is_primary`, `is_default`, `featured` — through `FILTER_VALIDATE_BOOLEAN` before validation, so `"false"`, `"0"` and `"off"` all mean false. A JSON client is unaffected. This is the kind of bug that only shows up when someone deactivates a category through a form and watches it stay live.

### Error

```json
{
  "success": false,
  "data": null,
  "meta": {},
  "errors": [
    {
      "code": "VALIDATION_ERROR",
      "message": "The email field is required.",
      "field": "email"
    }
  ]
}
```

`data` is always `null` on error. `field` is `null` for errors that are not tied to one input.

`code` is the stable part the SPA switches on. `message` is developer-facing English and may change; the SPA owns the UI error copy. Status codes are stable; messages are not.

One class owns this shape: `App\Support\ApiResponse`. Controllers call it instead of building `response()->json()` by hand.

## Error codes

| `code` | HTTP | Raised by |
|--------|------|-----------|
| `BAD_REQUEST` | 400 | Malformed `HttpException` |
| `UNAUTHENTICATED` | 401 | `AuthenticationException` |
| `FORBIDDEN` | 403 | `AuthorizationException`, `AccessDeniedHttpException` |
| `NOT_FOUND` | 404 | `ModelNotFoundException`, `NotFoundHttpException` |
| `METHOD_NOT_ALLOWED` | 405 | Wrong verb for a known URI |
| `CONFLICT` | 409 | Stock, duplicate payment |
| `VALIDATION_ERROR` | 422 | `ValidationException`, one `errors[]` entry per failed rule |
| `TOO_MANY_REQUESTS` | 429 | Rate limiter |
| `SERVER_ERROR` | 500 | Anything unexpected |
| `SERVICE_UNAVAILABLE` | 503 | Maintenance, dependency down |
| `HTTP_ERROR` | other | Any other framework `HttpException` — including `419` for a stale CSRF token |

### Status codes we do not use for errors

`204 No Content` is not used: the envelope is mandatory, so a successful delete answers `200` with `data: null`.

## What is never returned

Production responses (`APP_DEBUG=false`) never contain stack traces, SQL, file paths, class names, or configuration values. An unexpected error answers exactly:

```json
{
  "success": false,
  "data": null,
  "meta": {},
  "errors": [
    { "code": "SERVER_ERROR", "message": "An unexpected error occurred.", "field": null }
  ]
}
```

While `APP_DEBUG=true` the 500 entry gains an extra `debug` key (exception class, message, file, line) so local work is not blind. The SPA must ignore `debug` — it is absent in production and its presence is not part of the contract.

## Authentication architecture

The storefront is a first-party SPA, so it uses **Sanctum SPA cookie** auth, not bearer tokens. Laravel treats a request from a host listed in `SANCTUM_STATEFUL_DOMAINS` as stateful, so it gets the session cookie and CSRF protection; a request from anywhere else gets neither, and the auth endpoints answer `400`.

During development the SPA and the API must share a hostname (`localhost`), or the session cookie is written to the wrong host and every request looks unauthenticated. `http://localhost:5173` is the expected dev frontend origin.

### The CSRF handshake, step by step

Every request the SPA makes carries `withCredentials: true`. That is what makes the browser send and store cookies at all — without it the session cookie is never sent back and every request looks like a guest:

1. On boot the SPA calls `GET /sanctum/csrf-cookie` (204, no body). Laravel sets the `XSRF-TOKEN` cookie and the session cookie (`config('session.cookie')`) in the response.
2. The SPA reads `XSRF-TOKEN`, URL-decodes it, and echoes it in the `X-XSRF-TOKEN` header on every `POST`/`PUT`/`PATCH`/`DELETE`.
3. `GET /api/v1/auth/me` then tells the SPA whether anyone is signed in.
4. On `POST /api/v1/auth/login` or `register`, the session cookie comes back with the response and the SPA is signed in.
5. After `POST /api/v1/auth/logout` the CSRF token rotates, so the SPA must call `GET /sanctum/csrf-cookie` again before its next write.

Axios does steps 2 for you when `xsrfCookieName`/`xsrfHeaderName` are left at their defaults and `withCredentials` is on.

**A stale token answers `419`, not `500`.** If the SPA posts with an `X-XSRF-TOKEN` the session no longer holds — an idle tab, or a write that follows a logout — the response is `419` with `code: "HTTP_ERROR"`:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [ { "code": "HTTP_ERROR", "message": "CSRF token mismatch.", "field": null } ] }
```

Treat that status as "re-fetch `GET /sanctum/csrf-cookie` and retry once" in the Axios interceptor. `HTTP_ERROR` is the fallback code for a framework `HttpException` with no code of its own; switch on the **status**, which is stable.

The endpoints that start a session answer `400 BAD_REQUEST` when the request brings no session at all — that is what happens if the SPA calls them from an origin that is not in `SANCTUM_STATEFUL_DOMAINS`, or without credentials:

```json
{ "success": false, "data": null, "meta": {},
  "errors": [
    { "code": "BAD_REQUEST",
      "message": "This endpoint authenticates with a session cookie. Send the request from an origin listed in SANCTUM_STATEFUL_DOMAINS and see docs/api/overview.md for the CSRF handshake.",
      "field": null }
  ] }
```

Phase 3 issues **no** bearer tokens. `personal_access_tokens` exists because Sanctum requires it, and it stays unused until a non-browser client needs it. If one ever does, tokens are issued separately — the endpoints above are session-only by design.

See [ADR-006](../decisions/ADR-006-authentication.md) and [ADR-010](../decisions/ADR-010-role-model.md).

## Configuration the auth surface needs

| Variable | Why it matters | Local value |
|----------|----------------|-------------|
| `FRONTEND_URL` | Base URL of the password-reset link that is mailed out (`config('app.frontend_url')`) | `http://localhost:5173` |
| `SANCTUM_STATEFUL_DOMAINS` | Which hosts are treated as the first-party SPA and get a session instead of a token | `localhost,localhost:5173,…` |
| `CORS_ALLOWED_ORIGINS` | Which origins may send credentialed requests. No wildcard default — fail closed | `http://localhost:5173` |
| `SESSION_DRIVER` | Sessions must survive between requests for cookie auth to work. `database` locally, `array` in tests | `database` |
| `SESSION_DOMAIN` | Leave `null` while the SPA and the API share `localhost` | `null` |
| `SESSION_SECURE_COOKIE` | Must be `true` once the site is served over HTTPS | not set (`false`) |
| `SESSION_LIFETIME` | How long a session lasts, in minutes | `120` |
| `APP_URL` | The API's own URL, used by `url()`; not used for the reset link | `http://localhost:8000` |
| `MAIL_*` | Delivery of the reset link — see below | `MAIL_MAILER=log` |

`FRONTEND_URL`, `CORS_ALLOWED_ORIGINS`, and `SANCTUM_STATEFUL_DOMAINS` all describe the same deployment and must be kept in step: adding a production origin means changing all three. Never pair a credentialed endpoint with a wildcard origin — a browser rejects it anyway, and `config/cors.php` has no `*` default.

### Password-reset mail

Locally `MAIL_MAILER=log`, so **nothing is delivered**: the whole message, link included, is written to `backend/storage/logs/laravel.log`. Copy the URL from there. The feature itself is exercised by the test suite through the `array` transport, which is why this limitation does not hide a broken link.

A real deployment needs a working transport in `.env`:

```
MAIL_MAILER=smtp
MAIL_HOST=…
MAIL_PORT=…
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS="noreply@…"
```

`.env` is gitignored and `.env.example` carries placeholders only. Never commit real credentials.

Reset tokens are stored hashed in `password_reset_tokens` (created by the framework migration), expire after 60 minutes (`config('auth.passwords.users.expire')`), and are deleted when spent. The broker also refuses to send a second link for the same address within 60 seconds.

### Known limitations

- **No email verification.** `email_verified_at` is always `null` and there is no verification endpoint — it needs reliably delivered mail, which is not configured yet. Nothing in the API gates on it.
- **No SMS OTP.** Out of scope for this phase.
- **No role management.** There is no endpoint, public or otherwise, that changes a role. Roles are changed by editing the database; an admin UI arrives with the admin phase. See [ADR-010](../decisions/ADR-010-role-model.md).
- **No bearer tokens.** Non-browser clients cannot authenticate yet.
- **Reset does not sign you in**, and `forgot-password` deliberately tells you nothing about whether an address exists — so the SPA must word its own confirmation carefully.
- **The password policy is `Password::defaults()`** (minimum 8 characters) with no breach-list check.
- **API messages are English.** `APP_LOCALE=en`, and both the backend validation messages and the SPA frontend are consistently localized in US English, while `code` + `field` remain stable for structured client handling.

### Known limitations — catalog (Phase 4)

- **Search is a `LIKE '%term%'` over three columns** (upgraded in Phase 20 to Meilisearch + `DatabaseProductSearchEngine` fallback with `TextNormalizer`): `%` and `_` in a search term are escaped, so searching for `50%` means "50%".
- **No in-stock filter, and no stock anywhere.** §8 of the Phase 4 brief allows filtering on availability only when a reliable inventory source exists, and there is none — no `inventory_balances` table, and no `stock` column to misuse. Inventing stock numbers to populate a filter would have been worse than omitting it. Stock arrives with the inventory phase.
- **The product listing carries no image.** `ListProducts` eager-loads each product's primary image, but `ProductResource` does not yet expose it, so a storefront grid has to fetch the detail route or use whatever `categories` gives it. Adding the key is a one-line change in `ProductResource` when the storefront needs it — worth doing deliberately, because it changes the listing's response shape.
- **There is no attribute listing endpoint**, public or admin. Attributes are managed one at a time by id, and a product's declared axes and their values come back through the product itself. A dictionary browser belongs to the admin UI phase.
- **No brand logo upload.** `brands.logo_path` exists and is returned, but there is no endpoint that sets it: it is not in any Form Request's rules, so a client payload cannot write it. Until there is an upload endpoint, the column is populated by hand and `logo_path` is a raw storage key, not a URL.
- **`compare_price_cents` is stored and returned as the strike-through comparison price.** It is the "was" price a storefront displays when discounting a variant, and the API guarantees it is never below the active price it is compared against.
- **Price filters mean "at least one active variant is in range"**, not "the product's price is in range". A product with a `$50.00` (`5000` cents) variant and a `$900.00` (`90000` cents) one matches both `max_price_cents=10000` and `min_price_cents=80000`. That is the honest reading of a catalog where the variant is the sellable unit.
- **Images are served as uploaded.** No thumbnails, no responsive variants, no conversion, no EXIF stripping. `size_bytes`, `width` and `height` are recorded at upload time from the original bytes.
- **`php artisan storage:link` has not been run on this machine.** The `public` disk does generate a URL — `config('filesystems.disks.public.url')` is `APP_URL` + `/storage` — but `backend/public/storage` does not exist, so every image URL it hands out currently `404`s in a browser. The upload, the metadata, the URL generation and the deletion logic are all exercised by tests against a faked disk; no test can prove a symlink is there, so run `php artisan storage:link` in a real environment (see *Catalog images and storage* below).
- **No product counts on the category tree**, and no `parent` object on a category node — only `parent_id` and `children`. Both are easy to add and neither is needed by anything yet.

## Catalog images and storage

Uploads (`POST /api/v1/admin/products/{product}/images`) go through Laravel's filesystem, configured in `config/catalog.php`:

| Key | Default | Meaning |
|-----|---------|---------|
| `disk` | `public` (`CATALOG_IMAGE_DISK`) | The filesystem disk the bytes are written to |
| `max_kilobytes` | `4096` (`CATALOG_IMAGE_MAX_KB`) | Upload ceiling. Over it is a `422` |
| `allowed_mimes` | `jpg`, `jpeg`, `png`, `webp`, `gif` | An allow-list of **extensions**, not MIME subtypes |

Four things about that table are load-bearing:

- **`allowed_mimes` holds extensions, not MIME subtypes.** Both the `mimes:` rule and the upload Action compare against `UploadedFile::extension()`, which derives the extension from the file's *detected* type. A real JPEG reports `jpg`, not `jpeg`, so both spellings are listed. Dropping `jpg` would reject every JPEG a browser uploads, and the `mimes` rule would not catch the disagreement — Laravel merges jpg/jpeg into its own rule parameters, so the request would pass validation and the Action would answer `422`. An allow-list is what keeps an SVG out: an SVG passes Laravel's `image` rule, and it can carry inline `<script>`.
- **The storage key is generated server-side**, as `catalog/products/{product_id}/{ulid}.{extension}`. The uploaded filename is discarded entirely, so `../../evil.php.jpg` becomes a ULID, and the extension comes from the detected type rather than from whatever the client typed. A file whose bytes are a script answers `422` and leaves no row and no file behind.
- **The response carries a `url`, never a `path`.** `ProductImageResource` has no `path` and no `disk` key, and `url` is asked of the disk rather than assembled from the key. A disk with no public URL yields `url: null` rather than a plausible link that 404s.
- **Deleting an image deletes the file only when nothing else points at it**, counting soft-deleted rows — a file two rows share survives the first delete and goes with the last. Deleting an image row is a soft delete; the row stays recoverable, and the file is what actually goes.

In a real environment, `php artisan storage:link` is required once for the `public` disk to be reachable over HTTP. It has not been run on this machine (see *Known limitations*).

## CORS

There is no `*` wildcard. `CORS_ALLOWED_ORIGINS` is a comma-separated allow-list read from `.env`, and an unset value allows nothing. `Access-Control-Allow-Credentials` is `true`, so a wildcard would be rejected by browsers anyway.

## Rate limiting

Every route in the `api` group sits behind the blanket `api` limiter: **60 requests per minute, keyed by user id when authenticated and by IP otherwise**, answering `429` with `code: TOO_MANY_REQUESTS` and a `Retry-After` header.

Three named limiters sit on top of it, all keyed by IP, defined in `AppServiceProvider` and opt-in per route via `throttle:<name>`:

| Limiter | On | Limit |
|---------|----|-------|
| `login` | `POST /api/v1/auth/login` | 10/min |
| `register` | `POST /api/v1/auth/register` | 5/min |
| `password-reset` | `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password` | 5/min |

These are coarse IP ceilings that count every request, successful or not. They are **not** the brute-force control — that one counts only failures, keyed by email + IP, and lives in `LoginUser` (see *POST /api/v1/auth/login* above). A limiter that counted successful logins would penalise honest users without slowing a guesser down. Limiters for checkout and payment callbacks arrive with those features.

The catalog endpoints — public and admin — carry only the blanket `api` limiter. That is deliberate: they are read-mostly, an image upload is the only expensive one, and a dedicated limiter for it would be a guess until there is real traffic to measure. Adding one is a `throttle:` name in `AppServiceProvider` plus an entry on the route.

## Money

Money in `data` is an integer count of **USD cents**. The SPA formats US Dollars (`$X.XX`) in the UI. Never send decimals.

Money-bearing fields are named for their unit — `price_cents`, `compare_price_cents`, `min_price_cents`, `max_price_cents` — so dollar/cent mismatches never occur silently. In the catalog there is exactly one writable price: a variant's `price_cents`. It is stored as a `BIGINT UNSIGNED`, validated as a non-negative integer, and a product has no price column at all, so a `price_cents` posted to a product endpoint is ignored rather than honoured. Every price is written by an authorized admin and never taken from a client as truth.

## Dates

Timestamps are stored and returned in UTC, Gregorian, and rendered in `en-US` in the SPA. `APP_TIMEZONE` must stay `UTC`; `APP_DISPLAY_TIMEZONE` (`UTC`) is for user-facing labels. See `docs/architecture/database.md`.

## Versioning

All JSON APIs live under `/api/v1`. A breaking change means `/api/v2`, not a silent change to `/api/v1`. See [ADR-007](../decisions/ADR-007-api-versioning.md).
