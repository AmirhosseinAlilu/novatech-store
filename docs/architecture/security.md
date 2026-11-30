# Security architecture

The **Laravel API is the security boundary**. React route guards and hidden buttons are UX only.

## Do not trust the client

- Prices, discounts, coupon validity
- Stock and availability
- Roles and permissions
- User ids in URL as proof of ownership

## Controls (phased)

| Threat | Direction |
|--------|-----------|
| IDOR | Policies: user may only read/update own orders, addresses, carts |
| Mass assignment | `$fillable` / `$guarded` + Form Requests; never `request()->all()` into models |
| XSS | React text escaping; admin HTML later with an allowlist if needed |
| SQL injection | Eloquent/bindings; no concatenated SQL |
| Uploads | MIME + size + stored outside executable web root; no user-controlled paths |
| Brute force | Throttle on login, register, forgot password, coupon apply |
| Coupon abuse | Server rules + redemption caps + rate limit |
| Oversell | Inventory reservation + row locks |
| Admin | Permission middleware on `/api/v1/admin/*` |
| Secrets | `.env` gitignored; `.env.example` without secrets |
| CORS / cookies | Sanctum stateful domains; `SameSite`; SPA `withCredentials` only to known origins |
| Errors | Generic 500 body; details in logs |

Sanctum SPA cookies: no access token in `localStorage`. CSRF cookie for mutating requests.

## What Phase 3 actually implemented

| Control | Where |
|---------|-------|
| Password hashing | `User` casts `password` to `hashed`; no code hashes by hand, nothing double-hashes |
| Password policy | `Password::defaults()` in the Form Requests — one place to tighten |
| Rate limits | `AppServiceProvider`: blanket `api` 60/min; `login` 10/min, `register` 5/min, `password-reset` 5/min, all per IP |
| Brute force | `LoginUser`: 5 failed attempts per email + IP per minute, then `429` with `Retry-After`. Counts failures only, so honest sign-ins cannot lock anyone out |
| Account enumeration | Login answers one message for a wrong password and an unknown address; `forgot-password` always answers identically; `reset-password` answers identically for a bad token and an unknown address. No `exists:users,email` rule anywhere it would leak |
| Session fixation | `session()->regenerate()` after login and after registration |
| Session invalidation | Sanctum's `AuthenticateSession`: changing or resetting a password keeps the current device in and refuses every other one on its next request |
| CSRF | Sanctum stateful pipeline; `ResetPassword::createUrlUsing()` keeps the mailed link pointing at the SPA instead of a non-existent API route |
| Authorization | `EnsureUserHasRole` (`role:admin,support`) answers `401` for a guest and `403` for the wrong role. The only place a role decides access |
| Mass assignment | `role` is absent from `User::$fillable` and from every Form Request, so a public payload cannot promote itself |
| Secrets | `.env` gitignored; `.env.example` holds placeholders only — no real credentials |
| Log hygiene | Login/registration never log a credential; the exception renderer strips internals in production |

Not built, deliberately: a permission matrix, role management endpoints, email verification, API tokens. `UserRole` is a string column with three cases — see [ADR-010](../decisions/ADR-010-role-model.md).

A full RBAC matrix is deferred until an endpoint actually needs finer granularity than "holds this role"; Phase 14 revisits the hardening of the whole surface. Anything added to `/api/v1/admin/*` needs `role:` or a Policy at the route, not a hidden button in React.

## What Phase 4 actually implemented

| Control | Where |
|---------|-------|
| Catalog authorization | All 21 catalog writes live under `/api/v1/admin/*` behind `auth:sanctum` + `role:admin`. `AdminAuthorizationTest` walks the router — not a hand-written URL list — and fails if any write route exists outside the group, then asserts a guest gets `401` and a customer `403` on every one of them **with nothing written** |
| IDOR on nested routes | `scopeBindings()` everywhere a child is resolved under a parent: `/admin/products/7/variants/99` answers `404` when variant 99 belongs to another product, and an attribute value filed under a different attribute cannot be renamed through this one's path |
| Unpublished data | `scopePublished` is applied first and unconditionally in `ListProducts` and the product detail query, so a draft or archived product never enters the query rather than being filtered out at the end. An **inactive** taxonomy record is `404` on every public endpoint |
| No existence oracle | `404` for a draft product, an archived product, an inactive category and a nonexistent slug are the same response. Anything else would let a stranger watch a competitor's unpublished catalog change state |
| Mass assignment | Every catalog write goes through a Form Request and only `validated()` reaches the Action. `path`, `disk`, `mime`, `width`, `height`, `size_bytes` and `logo_path` appear in **no** rule set, so a payload cannot set them — a `logo_path` of `../../.env` leaves the column null |
| Price integrity | A price is an integer written only by an authorized admin. There is no price column on `products`, so a product-level `price_cents` in a payload is dropped rather than stored. No endpoint accepts a price from a customer |
| SQL injection — ordering | `?sort=` is only ever a **key** into `config/catalog.php`; the column and direction come from the map. An unknown value is a `422` |
| SQL injection — filtering | Every filter value is bound. `?search=` escapes `%` and `_` before building its `LIKE`, so a literal `%` matches a literal `%` instead of every row |
| Upload validation | An extension allow-list plus Laravel's `image` rule plus a size ceiling. A PHP script named `shell.jpg` and an SVG (which passes the `image` rule and can carry inline script) are both refused with no row and no file left behind |
| Upload paths | The storage key is generated server-side as `catalog/products/{product_id}/{ulid}.{extension}`. The client's filename is discarded entirely, so `../../evil.php.jpg` has nowhere to go, and the extension comes from the detected bytes rather than the typed name |
| Executable uploads | The `public` disk root is `storage/app/public`, outside the document root. Nothing uploaded is mapped to a PHP handler |
| Path disclosure | `ProductImageResource` carries a `url` asked of the disk and has no `path` or `disk` key. `ProductImage::publicUrl()` returns `null` for a disk with no public URL rather than a plausible link that 404s |
| File deletion | An image row is soft-deleted, and the file goes only when no other row — soft-deleted rows included — points at the same disk and key |
| Image authorization | Uploads and image edits are catalog writes: admin only, and an image belonging to another product answers `404` under this product's route |
| Cycle safety | A category cannot be its own parent or be moved beneath its own descendant. The walk is bounded by `config('catalog.max_category_depth')`, so a corrupted tree cannot become an infinite loop |

Not built, deliberately, in the catalog: rate limiting specific to uploads (the blanket `api` limiter covers it), image re-encoding or EXIF stripping, an image allow-list by *content* rather than by extension, and any per-product permission finer than "is an admin". All four are Phase 14 concerns.
