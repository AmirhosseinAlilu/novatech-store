# Frontend architecture

## Stack

- React 19 + Vite + TypeScript (strict)
- React Router (data router, `createBrowserRouter`, lazy routes)
- TanStack Query (+ devtools)
- Zustand
- Axios (single instance)
- React Hook Form + Zod + `@hookform/resolvers`
- Tailwind CSS v4 (CSS-first config, `@tailwindcss/vite`)
- lucide-react, clsx + tailwind-merge
- `@fontsource-variable/inter` — self-hosted variable font, no CDN
- Vitest + React Testing Library + jest-dom + jsdom

Target Node: **22 LTS** (`.nvmrc`). TypeScript config: `strict`, `noUncheckedIndexedAccess`, `verbatimModuleSyntax`, alias `@/` → `src/`.

## Folder structure

```text
src/
├── app/                 # providers (QueryClient, Router, Toaster), ErrorBoundary
├── routes/              # route table, guards, paths.ts
├── layouts/             # RootLayout, AccountLayout, AdminLayout
├── pages/               # thin route components, incl. errors + dev gallery
├── features/<name>/     # { api.ts, queries.ts, components/, types.ts, *.ts }
├── components/
│   ├── ui/              # design-system primitives
│   ├── common/          # cross-feature pieces
│   └── layout/          # Header, Footer, Container, MobileBottomNav
├── lib/                 # http client, queryClient, env, cn, formatters, serialize
├── stores/              # Zustand stores (uiStore, toastStore, recentSearchesStore)
├── hooks/               # generic hooks (useDebouncedValue, useMediaQuery)
├── types/               # api envelope types
├── styles/              # index.css — Tailwind + @theme tokens + base styles
└── constants/           # app strings, nav items, feature flags
```

No top-level `services/` folder: API functions live in `features/*/api.ts`, HTTP plumbing in `lib/http`. Pages stay thin; no business logic in components; no Axios calls outside `features/*/api.ts`.

## State split

**TanStack Query (server state):** products, categories, brands, search, auth — every GET that can be stale. The current user lives in the cache under `['auth','me']` (`retry:false`, 401 → guest). Mutations never auto-retry.

**Zustand (client state):** mobile menu, search overlay, theme, guest recent searches. Never API data. Persist only non-sensitive prefs.

QueryClient defaults: `staleTime` 60s, `gcTime` 5min, `refetchOnWindowFocus:false`, `retry` ≤ 2 for network/5xx (never 4xx). `MutationCache.onError` shows a toast for non-422 errors; 422 is for the form.

## Auth & CORS

Sanctum **SPA cookie mode**: `withCredentials:true`, XSRF header, `GET /sanctum/csrf-cookie` before mutating calls; on 419 refresh and retry once. The dev Vite proxy maps `/api` and `/sanctum` to `http://127.0.0.1:8000`, so the browser sees one origin and cookies work without CORS pain. `VITE_API_BASE_URL=/api/v1`.

Route guards are UX only — the backend remains authoritative.

## HTTP client

One Axios instance: env-driven base URL, JSON headers, `Accept-Language: en`, 15s timeout. Response interceptor normalizes everything into `ApiError` (`{status, message, errors, code, isNetworkError}`). Helpers: `unwrap`, `getErrorMessage`, `getFieldErrors`.

User-facing fallback messages: 400/401/403/404/409/422/429/500/network. 401 → registered `onUnauthorized` handler (clears `['auth','me']`).

`serializeProductFilters` matches the Phase 5 contract: `attr[color]=black,blue`, comma-joined `brand`, booleans as `1/0`, empty values dropped. Env validated with Zod at startup.

## Routing

Every route lazy-loaded; paths from `paths.ts`. `errorElement` on every layout route. `RequireAuth`/`RequireGuest`/`RequireRole` with loading state. DEV-only `__dev/components` gallery gated by `import.meta.env.DEV`.

## Theme & Directionality

`<html lang="en" dir="ltr">`. Self-hosted Inter variable font (`@fontsource-variable/inter`). Design tokens in `@theme` — CSS variables so dark mode can be added later. `Ltr` component for mixed-direction technical strings. `Intl` (`en-US` / `USD`) formatters for prices and dates.

Logical utilities only (`ms-*`, `pe-*`, `start-*`, `end-*`). `scripts/check-rtl.mjs` fails on physical-direction classes.

## Layout

`Header` (desktop + mobile), `MobileBottomNav`, `Footer`, `Container`, skip-to-content, landmarks. `RootLayout` with `<Outlet/>` + `<Toaster/>`. Nav items in `constants/` (admin-managed nav arrives in Phase 12).

## API layer rules

- `features/*/api.ts` owns the calls; `lib/http` owns the plumbing.
- `types.ts` is the contract — taken from `docs/api/products.types.ts`.
- No Axios calls outside `features/*/api.ts`.
- No API data in Zustand.
- Forms use React Hook Form + Zod; 422 maps to fields.

## Error handling table

| Status | Message | Behavior |
|---|---|---|
| 0 | Connection error | `isNetworkError`, retry banner |
| 400 | Bad request | show message |
| 401 | Please sign in to continue | clear user, `onUnauthorized` |
| 403 | Access denied | show ForbiddenPage |
| 404 | Resource not found | show NotFoundPage |
| 409 | Request conflict | show message |
| 422 | Validation error | field errors on form |
| 429 | Too many requests | show retry-after |
| 500 | Server error | show generic error |

## Dependency table

| Package | Why | Alternative | Maintenance |
|---|---|---|---|
| react-router | routing | Next.js routing | official |
| @tanstack/react-query | server state | SWR | maintained |
| zustand | client state | Redux Toolkit, Jotai | maintained |
| axios | HTTP client | fetch | maintained |
| react-hook-form | forms | Formik | maintained |
| zod | validation | Yup | maintained |
| @hookform/resolvers | RHF + Zod | — | maintained |
| tailwindcss | styling | CSS Modules | maintained |
| @tailwindcss/vite | Tailwind v4 plugin | PostCSS | official |
| lucide-react | icons | react-icons, heroicons | maintained |
| clsx + tailwind-merge | class helpers | — | tiny |
| vitest | test runner | Jest | maintained |
| @testing-library/react | component tests | — | maintained |

## Cart, Wishlist & Compare (Phase 8)

### Guest vs authenticated cart

Two backends, one shape:

| Mode | Read | Write | Storage |
|---|---|---|---|
| Guest | `POST /cart/quote` | localStorage | `lines: {variantId, quantity}[]` |
| Auth | `GET /cart` | server | `carts`, `cart_items` |

The `useCart()` hook returns the same `CartPayload` for both so a component never knows which backend answered.

### The merge rule

Idempotent by design: final quantity = `max(server_qty, guest_qty)` capped at stock limit. Retrying the same merge produces the same cart — a retried login or a second tab cannot double quantities.

The guest store is cleared only after a successful merge; on failure it is kept and the next app load retries.

### Why the cart doesn't reserve stock

`available` = "could this be bought right now", not "is this set aside". Reservation happens at checkout in Phase 9 — the cart validates against available stock at add/update and shows issues, it never guarantees availability.

### Why user-specific data stays out of cached resources

`is_wishlisted` and cart info are not added to Phase 5 listing/detail resources — a listing that knows which products are saved is a different response per user, and a cached listing must serve everyone.

### State split

- `guestCartStore` (Zustand persist) — identifiers + quantities only
- `compareStore` (Zustand persist) — ids only, never product data
- Cart/wishlist/compare server state lives in TanStack Query
- `recentSearchesStore` — guest search history

### FEATURES flags

`src/constants/features.ts` → `{ cart: true, wishlist: true, compare: true }` flipped in Phase 8. `BUY_NOW_TARGET = 'cart'` until Phase 9.

## Storefront (Phase 7)

### Filter-URL contract

The listing's state is the URL — never a store.

| Param | UI | API | Rule |
|---|---|---|---|
| `q` | search box | `?q=` | 2–100 chars |
| `category` | sidebar | `category=slug` | slug, subtree |
| `brand` | sidebar checkbox | `brand=a,b,c` | comma slugs, ≤10 |
| `price_min/max` | price inputs | `price_min/max` | integer USD cents |
| `min_discount` | rating group | `min_discount` | 1–99 |
| `in_stock` | checkbox | `in_stock=1/0` | boolean |
| `min_rating` | radio group | `min_rating` | 1–5 |
| `attr[slug]` | attribute checkboxes | `attr[slug]=v1,v2` | dynamic, AND across attrs |
| `sort` | sort control | `sort` | enum |
| `page` | pagination | `page` | ≥1 |
| `per_page` | hidden | `per_page` | 1–48 |

Every change except `page` resets `page` to 1. Changing category scope drops attribute filters that do not apply. Unicode digits are normalised to ASCII before parse.

### Variant selection

`features/products/variantSelection.ts` — pure functions so it is testable without rendering.

- `initialSelection`: `?variant=` > `default_variant_id` > first in-stock
- `findMatchingVariant`: selection → variant, or null
- `isValueAvailable`: variant exists, is_active, in_stock, under other selections
- `resolveSelection`: snap to valid combination when a click would dead-end
- `hasVariantSelection`: single-variant products render no selector

Selection is synced to `?variant=` with `replace`.

### Search combobox

ARIA `combobox` on the input, `listbox` on the panel, `aria-activedescendant` on the active option. Arrow keys navigate, Enter picks, Esc closes, input's own Enter submits to `/search?q=`.

Empty input shows recent searches (guest → localStorage store, user → API `/search/history`) plus popular terms. Typing shows grouped suggestions: products (thumbnail+price), categories, brands, popular terms.

### SEO rules

| Page | canonical | robots | og:image |
|---|---|---|---|
| `/` | `/` | index | — |
| `/products` | `/products` | index, follow | — |
| `/products?...` | `/products` | noindex | — |
| `/products?page=N` | `/products?page=N` | index | — |
| `/category/:slug` | `/category/:slug` | index | category's image |
| `/search?q=...` | — | noindex | — |
| `/products/:slug` | `/products/:slug` | index | product's og_image |

SPA SEO limitation: client-rendered, so prerender/SSR is a Phase 13 concern.

### FEATURES flags

`src/constants/features.ts` → `{ cart, wishlist, compare } = false`. When false: card-level buttons not rendered; product page purchase panel fully built but add-to-cart renders disabled with a note. Phase 8 flips the flag.

### Homepage section registry

Each section: `[{ id, queryHook, Component }]` — own query, own skeleton, own error boundary. Failure of one section does not break the page. A section with nothing renders nothing.

Sections: category tiles, Deals & Discounts (`min_discount=1+sort=biggest_discount`), Best Sellers (`sort=popular`), Newest (`sort=newest`), Top Rated (`sort=best_rated`), brands (when brand API lands).

Product rows: native CSS scroll-snap + prev/next buttons, LTR-aware `scrollBy`, hidden on touch.

### Honesty decisions

- Hero banner: Phase 12 (admin content), not built
- Flash sale: Phase 12, not built
- Blog: Phase 13, not built
- Newsletter: no backend, not built
- "Recommended": no engine — "Top Rated" (`sort=best_rated`) instead
- Cart/wishlist/compare: FEATURES=false, not rendered

## Checkout (Phase 9)

### Routes

`/checkout` is a nested `CheckoutLayout` with three steps — `/checkout`
(address, the index), `/checkout/shipping`, `/checkout/review` — all behind
`RequireAuth`. `/checkout/result/:orderNumber` is where the gateway sends the
customer back. `/payment/mock/:authority` is the mock bank page, registered
only under `import.meta.env.DEV` so a production build cannot render it.

`/account/addresses` is the address book the checkout's address step and the
account nav both reach.

### checkoutStore — the idempotency key's job

`useCheckoutStore` (Zustand, persisted to **sessionStorage** not
localStorage — a new tab gets a fresh checkout, a refresh keeps it) holds the
step, `addressId`, `shippingMethodCode`, `couponCode`, `note`, and
`idempotencyKey`. The key is minted once per checkout and **reused on
retries** — a double-click or a dropped connection answers the same order.
It rotates only on `reset()` (after a successful placement). A Zod schema
guards rehydration so a stale or hand-edited blob fails back to defaults.

### The number flow

`POST /checkout/summary` re-prices the server cart on every choice change —
the query key carries `(addressId, shippingMethodCode, couponCode)` so each
combination gets its own cached answer. The review step's "pay" button sends
that `grand_total` as `expected_total`; the backend recomputing a different
number answers `totals_changed` and the UI re-fetches rather than charging a
stale price.

### Payment handoff

After `POST /checkout/orders` creates the order, `POST /orders/{n}/pay`
returns `redirect: {url, method, fields?}`. `redirectToGateway` does
`location.assign` for GET or submits a hidden form for POST — the page
leaves, no SPA history entry mid-payment. The result page polls the order
every 5s while `awaiting_payment`, shows the `expires_at` countdown, and
offers retry/cancel.

### Errors

Checkout error codes arrive in the envelope's `errors[].message` (the
`field` is the form field). `COUPON_ERROR_MESSAGES` maps the `coupon_*`
codes to readable messages; `totals_changed` opens a re-review dialog rather than a
toast.

## Orders & Notifications (Phase 10)

### Filter-URL contract

`/orders` reads `?status`, `?q`, `?page` through `useOrderFilters` — the URL
is the single source of truth, exactly like the product listing.
`useSearchParams` writes `replace` on filter changes so history stays clean;
invalid values are dropped via a Zod schema rather than producing a 422 the
user cannot act on. `meta.counts` comes from the server's one grouped query
and drives the status tabs.

### Status presentation

`features/orders/status.ts` maps every `OrderStatus` to
`{label, icon, badge, stepIndex}` — text + icon, never colour alone. An
unknown future status falls back to a neutral badge using the API's
`status_label`, so a new status never breaks the list. The timeline walks
`PROGRESS_STEPS` (`placed → paid → processing → packed → shipped →
delivered`) as an accessible `<ol>`; `cancelled`/`refunded` render as a
distinct terminal state with the reason code.

### Countdown & server-time skew

The `expires_at` countdown uses `meta.server_time` from the detail
response — `server_offset = server_time − client_now` — so a device clock
off by minutes shows the real remaining window. It announces coarsely via
`aria-live` (not per second) and refetches when it hits zero.

### Invoice & print

`/orders/:n/invoice` renders inside `InvoiceLayout` — deliberately
chromeless — with `@page A4`, `print:` variants hiding controls, repeated
`<thead>` across pages, and `page-break-inside: avoid` on rows and the
totals block. It is a printable document, not a legal tax invoice.

### Notifications & polling

`unreadCount` polls every 60s **only while the tab is visible**
(`refetchIntervalInBackground: false`) plus refetch on window focus — no
websockets yet. Guests get no polling. The notifications page marks read
optimistically before navigating to `url`, and `isSafeInternalUrl` drops
anything that is not a relative shop path — a notification never navigates
off-site.

## Reviews & Q&A (Phase 11)

### Section structure & anchors

`#reviews` and `#questions` are full sections on the product page, not
hidden tabs — the Phase 7 rating summary's distribution bars are buttons
that apply the rating filter and scroll to `#reviews`. A hash URL lands on
the section and moves focus there, so a shared link or a fresh load opens
the right part of the page.

### Eligibility-driven UI

`useReviewEligibility` answers `can_review` + `reason` + `my_review` +
`limits` and the `WriteReviewCard` renders exactly one of four faces:
login prompt, purchase explanation, the customer's own review with edit /
delete, or the submit form. The form's Zod schema is built from the
server's `limits`, never hardcoded — a body bound that changes server-
side changes the form without a deploy.

### Image picker rules

`ImagePicker` validates client-side first: type (JPEG/PNG/WebP), size
(`limits.max_image_kb`), count (`limits.max_images`). `URL.createObjectURL`
previews are revoked on remove and on unmount — an image blob the page
forgot is leaked memory. `images.N` server errors map back to the right
thumbnails so the customer sees exactly which file failed.

### Why section filters are component state

The listing page's filters are URL state because the URL is the page.
The review section's sort / rating / images / verified filters are
component state — they are a detail inside a page that does not own the
URL, and a customer linking a filtered review list is not a workflow
anyone has asked for. The question's `answered` toggle is the same.

### Invalidation map

Submit / edit / delete invalidates `reviewKeys.eligibility`, `mine`, and
the product's public `list` — plus the product detail query, because the
rating summary's numbers live there. Login / logout invalidates
`eligibility` (a signed-in user may see a different answer).

### Privacy rules (client)

The author is always `display_name`, never a linked profile. Review and
question bodies render as plain text — `whitespace-pre-line`, never
`dangerouslySetInnerHTML`. `isSafeInternalUrl` accepts `#fragment`
fragments (`/products/x#reviews`) but still rejects `//host` and
`javascript:` — a notification's url is a relative shop path or nothing.

## Known limitations / risks

## Security architecture (Phase 14)

1. **Zero Secret Storage in Client Storage**:
   - Authentication tokens, passwords, and sensitive session credentials are never stored in `localStorage` or `sessionStorage`.
   - Stateful SPA cookie mode relies exclusively on `HttpOnly`, `SameSite=Lax`, and `Secure` cookies with automatic CSRF synchronization via Axios.
   - Enforced by automated static scanning (`node scripts/security-scan.mjs`).

2. **XSS & Injection Neutralization**:
   - ESLint rule `no-restricted-syntax` strictly bans `dangerouslySetInnerHTML`.
   - All user-generated text (reviews, questions, comments) is rendered as safe text nodes with whitespace preservation (`whitespace-pre-line`).
   - All external anchor tags enforce `rel="noopener noreferrer"`.

3. **Resilient Error & Rate-Limiting UX**:
   - `ApiError` captures backend `X-Request-Id` and `Retry-After` headers.
   - 429 Throttle responses trigger `useRetryAfterCountdown` providing a non-polled, accessible English countdown ("Please retry in N seconds").
   - 500 error boundaries render user-friendly tracking codes ("Reference ID") with a one-click copy button, preventing exposure of stack traces.

---

## Performance architecture (Phase 14)

1. **Bundle Size Budgets & Code Splitting**:
   - Automated budget verification (`npm run check:bundle`) guarantees:
     - Entry JS $\le 170\text{ KB}$ (measured $0.08\text{ KB}$ loader, $125.85\text{ KB}$ index).
     - Main CSS $\le 45\text{ KB}$ (measured $9.91\text{ KB}$).
     - Largest route chunk $\le 80\text{ KB}$ (measured $13.55\text{ KB}$).
   - Heavy administrative chunks, rich text editors, and secondary storefront routes are asynchronously lazy-loaded (`React.lazy`).

2. **Lazy Viewport Rendering**:
   - Non-critical homepage sections mount lazily using `useInView` (`IntersectionObserver`), firing network queries only when approaching the viewport.
   - Skeleton layouts match target aspect ratios to achieve $\text{CLS} \le 0.05$.

3. **Asset & Image Optimization**:
   - Hero and LCP images specify `fetchpriority="high"` without lazy loading.
   - Below-the-fold images enforce `loading="lazy"` and `decoding="async"` alongside responsive `sizes` attributes for WebP/JPEG variants.
   - Self-hosted Vazirmatn variable font is preloaded and served with `font-display: swap`.

4. **Network Resilience**:
   - Top-level `OfflineBanner` alerts users upon connection drops (`navigator.onLine` / `online` event listener) with accessible RTL announcements and smooth reconnection states.

