# Architecture Decision Record: SEO & Rendering Strategy (Phase 13)

Date: October 2026  
Status: Accepted & Implemented  
Authority: ADR-013

---

## 1. Context & Problem Statement

Modern headless e-commerce platforms face competing demands:
1. **Interactive Client Experience**: Fast client-side transitions, rich interactive filtering, instant cart updates, and optimistic mutations powered by React 19, TanStack Query, and Vite.
2. **Search Engine & Social Bot Crawlability**: Googlebot, Bing, Telegram, WhatsApp, Instagram, and Twitter link preview bots demand immediately available metadata in the initial HTML response: `<title>`, `<meta name="description">`, `<link rel="canonical">`, `<meta property="og:*">`, and Schema.org JSON-LD structured data. Non-JS social scrapers do not execute JavaScript.

A naive pure client-rendered SPA returns an empty `<div id="root"></div>` with generic fallback metadata, failing search ranking and producing blank social cards.

---

## 2. Decision: "SEO Shell" (Head Injection + Root Snapshot)

We chose the **SEO Shell** pattern instead of migrating to a full Node.js SSR runtime (Next.js/Remix) or implementing fragile user-agent cloaking.

### 2.1 How the SEO Shell Works
1. **Single Source of Authority**: The backend `SeoMetaResolver` and `StructuredDataBuilder` resolve metadata, breadcrumbs, and Schema.org data for any URL path.
2. **Web Route Fallback (`SpaShellController`)**:
   - For any incoming storefront web route (`/`, `/products/{slug}`, `/category/{slug}`, `/blog/{slug}`), Laravel intercepts the request.
   - It reads the Vite production `index.html` template.
   - It substitutes `<!--ssr-head-->` with canonical head tags, robots directives, OpenGraph/Twitter tags, and JSON-LD. Every injected tag carries `data-seo-ssr="1"`.
   - It substitutes `<!--ssr-root-->` inside `<div id="root">` with a lightweight, semantic HTML snapshot (`<h1>`, breadcrumbs, price, product image).
   - It returns the rendered HTML with real HTTP status codes (`200 OK`, `301 Moved Permanently`, `404 Not Found`).
3. **Seamless Client Mounting**:
   - When the user's browser executes the client bundle, React 19's `createRoot()` mounts into `<div id="root">`, replacing the snapshot without hydration mismatches.
   - The React `<Seo>` component identifies and cleanly removes `[data-seo-ssr="1"]` tags on initial mount, taking over client-side SPA route transitions.

---

## 3. Alternatives Considered & Rejected

| Option | Pros | Cons | Why Rejected |
|---|---|---|---|
| **Full SSR (Next.js / Remix / Vite SSR)** | Complete server-side rendering for every component | Requires running Node.js server in production alongside Laravel; complex dual-deployment; large rewrite | Out of scope; introduces Node.js operations and latency overhead |
| **Prerendering (SSG / Static HTML files)** | Zero server runtime cost | Catalog is dynamic (stock, price changes, new blog posts require full rebuild) | Cannot scale with dynamic e-commerce inventory |
| **Bot-Only User-Agent Sniffing (Prerender.io / Rendertron)** | Leaves SPA untouched for humans | High risk of Google cloaking penalties if bot and user content drift; third-party service dependency | Violates Google Search Essentials and reliability standards |

---

## 4. Key Guarantees & Constraints

1. **No Cloaking**: Every client (humans, Googlebot, Telegram bot) receives the exact same initial HTML response for a given URL.
2. **Escaping & Security**:
   - All injected titles, descriptions, and URLs pass through Laravel's `e()` escaping.
   - JSON-LD is encoded with `JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`. A title like `</script><script>alert(1)</script>` is completely neutralized.
3. **Structured Data Matches Visible Content**:
   - Price currency is configured as `USD` (converted from integer USD cents via `CurrencyForSchema`).
   - `aggregateRating` is emitted only when approved reviews count $\ge 1$.
   - Reviews are capped at the 5 most recent approved reviews.
4. **Single-Hop Redirects & Safety**:
   - Slugs are stored in UTF-8 (supporting clean ASCII slugs and international characters).
   - Renamed slugs trigger automatic 301 redirects (`slug_redirects`).
   - Chains are flattened (`A -> B -> C` collapses to `A -> C`).
   - Loops are rejected, and open redirects to external protocols are strictly forbidden.
