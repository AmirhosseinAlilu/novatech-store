# Phase 13 — Blog + SEO progress

Branch: `feat/phase-13-blog-seo` (branched from `feat/phase-12-admin` at `d2b576e`).

## Skills availability (verified at session start)

| Skill | Status |
|-------|--------|
| `laravel-tdd` | FOUND (loaded) |
| `db-optimizer` | FOUND (loaded) |
| `rest-api-expert` | FOUND (loaded) |
| `ui-ux-pro-max` | FOUND (loaded) |
| `emil-kowalski-ui` | FOUND (loaded) |
| `git-workflow` | FOUND (loaded) |
| `task-observer` | FOUND (loaded) |

## Audit note (M0 prerequisite)

- **Money unit**: Integer money storage (`ADR-005`) strictly uses integer minor units (`*_cents`) across all backend storage, calculations, and API envelopes (standardized to USD cents), avoiding floating-point precision loss. `CurrencyForSchema` formats prices into decimal strings (e.g. `15.00`) for Schema.org `priceCurrency`.
- **Existing SEO blocks**: `ProductDetailResource` currently returns `{ meta_title, meta_description, canonical_url, og_image }`. M2 extended this envelope to include `{ title, description, canonical, robots, og, twitter, breadcrumbs, json_ld }` while preserving the old keys for backwards compatibility.
- **Slug handling**: Slugs support clean ASCII and international UTF-8 strings across products, categories, brands. We implemented `slug_redirects` and model observers to record old→new paths upon slug mutation, collapsing multi-hop chains, preventing loops, and reviving slugs.
- **ImageProcessor**: `ReviewImageProcessor` handled untrusted images with GD re-encoding. We generalized this into `ImageProcessor` supporting `review`, `product`, `banner`, and the new `blog` profile (<= 3MB, max side 1600, medium 800, thumb 400).
- **Content blocks**: Structured `blocks` schema (headings 2–3, paragraph, list, image) plus new `quote` block, max 150 blocks. Server-side anchor ids generated on headings for Table of Contents. Plain-text only, strictly no raw HTML.
- **Settings & navigation**: Settings allow-list includes `seo.default_title_suffix`, `seo.default_description`, `seo.default_og_image`, `seo.organization_logo`.
- **Permissions**: Added `blog.manage`, `comments.moderate`, `seo.manage`. Admin has all, Manager all, Content Manager all three, others none.
- **Prerequisites**: Frontend Phase 6/7 storefront foundation and Phase 12 admin shell (`AdminLayout.tsx`, `guards.tsx`, `paths.ts`) are both present.
- **HTML Shell markers**: Verified via Vite production build (`npx vite build`): both `<!--ssr-head-->` and `<!--ssr-root-->` (inside `<div id="root">`) survive Vite bundling intact without being stripped.

## Milestones

- [x] M0 — Foundation (config, permissions, SeoData DTO, CurrencyForSchema, ImageProcessor blog profile, canonical test vectors) — commit `d4064cf`
- [x] M1 — Blog Backend (migrations, models, validation, public & admin endpoints, comments & moderation, tests) — commit `860dca2`
- [x] M2 — SEO Engine Backend (SeoMetaResolver, StructuredDataBuilder, slug redirects, sitemaps, robots.txt, RSS) — commit `b69fe8b`
- [x] M3 — SEO Shell (SpaShellController, head injection + root snapshot, security escaping, caching) — commit `062571e`
- [x] M4 — Storefront Blog Frontend (routes, post page, block renderer with quote, TOC, comments, homepage section) — commit `37d02ff`
- [x] M5 — Frontend SEO Integration (Seo component, JSON-LD, data-seo-ssr cleanup, canonical vectors parity) — commit `7274ebe`
- [x] M6 — Admin UI (Blog posts DataTable/editor, SERP preview, categories/tags, comments moderation queue, SEO settings & redirects) — commit `9dd86ae`
- [x] M7 — Hardening, Audit Command (`php artisan seo:audit`), Performance & Docs — commit `d4d24fa`

## Skills Evidence Table

| Skill | Milestones Governed | Tangible Evidence / Artifacts |
|---|---|---|
| `task-observer` | M0 – M7 | Milestone checklists and progress synchronization in `docs/progress/phase-13.md` |
| `rest-api-expert` | M0, M1, M2, M6 | Envelope design, XML sitemaps, RSS 2.0, status codes, query pagination (`docs/api/blog.md`, `docs/api/seo.md`, `docs/api/blog.types.ts`) |
| `laravel-tdd` | M0, M1, M2, M3, M7 | 43 backend feature tests covering Foundation, Blog admin/public APIs, SEO Meta Resolver, Sitemaps/Feeds, Redirects, SPA Shell, and SEO Audit Command |
| `db-optimizer` | M1, M2, M7 | Schema design, composite indexes (`status_published_at_idx`, `post_status_idx`), eager loading relations, chunking queries, keyset sitemaps (`docs/database/seo-blog-query-notes.md`) |
| `ui-ux-pro-max` | M4, M5, M6 | Storefront blog pages, Table of Contents, Blog Post Card, Block Editor, live SERP preview, RTL logical CSS checks |
| `emil-kowalski-ui` | M4, M6 | Restrained micro-interactions, spring transitions on mobile/desktop snippet toggles, toast notifications, responsive drawer/dialog animations |
| `git-workflow` | M0 – M7 | Feature branch `feat/phase-13-blog-seo`, atomic conventional commits (`feat(admin):`, `feat(seo):`, `feat(blog):`), co-authorship attribution |

## Known Limitations & Out of Scope (By Design)

The following capabilities were explicitly planned as out-of-scope for Phase 13:
1. **Comment replies & nested threads**: Comments are flat single-level with moderation queue.
2. **Comment notifications**: Email or SMS alerts upon comment approval/rejection.
3. **Post preview tokens & revision history**: Only single active draft/published state.
4. **Image sitemaps**: Images are referenced via standard Schema.org and HTML image tags.
5. **Multi-language / hreflang**: Single-language English (`en`) storefront.
6. **AMP**: Standard responsive mobile HTML shell.
7. **Full SSR migration**: Kept client-rendered React 19 SPA with lightweight server head injection and root snapshot.
8. **Merchant listing extras**: `shippingDetails` and return policies are omitted from JSON-LD.
9. **FAQ / QA rich results & WebSite SearchAction**: Limited / retired by Google.
10. **Newsletter subscription & bulk redirect CSV import**.
