# SEO Engine & Endpoints Specification (Phase 13)

Date: October 2026  
Status: Production-Ready  
Skills Applied: `rest-api-expert`

---

## 1. Overview & Authority Architecture

In this architecture, **one single authoritative backend engine** (`SeoMetaResolver` + `StructuredDataBuilder`) produces all titles, descriptions, canonical URLs, robots directives, social OpenGraph/Twitter cards, breadcrumb chains, and Schema.org JSON-LD scripts.

Clients (the SPA frontend and the web server) consume the resolver's output without duplicating or drifting SEO rules. The only mirrored logic is the canonical parameter filtering for product listing URLs, verified through shared test vectors (`docs/seo/canonical-test-vectors.json`).

---

## 2. Public XML Sitemaps

All sitemaps are generated on-the-fly or cached according to `seo.cache_ttl`. Sitemaps are referenced in the sitemap index at `/sitemap.xml`.

### 2.1 Sitemap Index: `GET /sitemap.xml`
Returns XML index referencing sub-sitemaps:
```xml
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <sitemap>
        <loc>http://localhost:5173/sitemaps/products-1.xml</loc>
        <lastmod>2026-10-25T12:00:00+03:30</lastmod>
    </sitemap>
    <sitemap>
        <loc>http://localhost:5173/sitemaps/categories.xml</loc>
        <lastmod>2026-10-25T12:00:00+03:30</lastmod>
    </sitemap>
    <sitemap>
        <loc>http://localhost:5173/sitemaps/blog.xml</loc>
        <lastmod>2026-10-25T12:00:00+03:30</lastmod>
    </sitemap>
    <sitemap>
        <loc>http://localhost:5173/sitemaps/pages.xml</loc>
        <lastmod>2026-10-25T12:00:00+03:30</lastmod>
    </sitemap>
</sitemapindex>
```

### 2.2 Sub-Sitemaps
- `/sitemaps/products-{chunk}.xml`: Partitioned into 10,000 URLs per file (`sitemap.chunk_size`). Includes only `status = 'active'` products.
- `/sitemaps/categories.xml`: Includes all active catalog categories with `priority="0.8"`.
- `/sitemaps/blog.xml`: Includes published blog posts, active categories, and tags meeting the floor threshold (`tag_index_min_posts >= 5`).
- `/sitemaps/pages.xml`: Static landing pages (`/`, `/products`, `/blog`).

---

## 3. Robots.txt: `GET /robots.txt`

The robots directive is dynamically rendered based on `config('seo.indexing_enabled')`:

### 3.1 Production Mode (`indexing_enabled = true`)
```txt
User-agent: *
Disallow: /admin/
Disallow: /account/
Disallow: /cart
Disallow: /checkout
Disallow: /api/
Allow: /

Sitemap: http://localhost:5173/sitemap.xml
```

### 3.2 Non-Production / Staging (`indexing_enabled = false`)
```txt
User-agent: *
Disallow: /
```
Prevents staging and test environments from being indexed or penalized for duplicate content.

---

## 4. RSS Feed: `GET /blog/feed.xml`

Valid RSS 2.0 XML feed of the 20 most recent published blog posts:
```xml
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title>NovaTech Store Blog</title>
    <link>http://localhost:5173/blog</link>
    <description>Latest articles and buying guides</description>
    <language>en-us</language>
    <atom:link href="http://localhost:5173/blog/feed.xml" rel="self" type="application/rss+xml" />
    <item>
      <title>Laptop Buying Guide</title>
      <link>http://localhost:5173/blog/laptop-buying-guide</link>
      <guid isPermaLink="true">http://localhost:5173/blog/laptop-buying-guide</guid>
      <description>Article summary...</description>
      <pubDate>Sun, 25 Oct 2026 10:30:00 +0000</pubDate>
    </item>
  </channel>
</rss>
```

---

## 5. Admin SEO Redirects API (`/api/v1/admin/seo/redirects`)

Permission: `seo.manage`

- `GET /api/v1/admin/seo/redirects`: Paginated redirect rules, searchable by `from_path` or `to_path`.
- `POST /api/v1/admin/seo/redirects`:
  - Body: `{ "from_path": "/old-url", "to_path": "/new-url", "status_code": 301 }`
  - Validates:
    - Internal paths only (starting with `/`). Rejects open redirects (`http://`, `https://`, `//`).
    - Loop prevention (`from_path !== to_path`).
    - Chain flattening (if `B -> C` is added while `A -> B` exists, `A -> B` is updated to `A -> C`).
    - Reviving slugs: if old slug is recreated, existing redirect is purged.
- `DELETE /api/v1/admin/seo/redirects/{id}`: Deletes a redirect rule.

---

## 6. SPA SEO Shell (`SpaShellController`)

Route fallback on web routes: serves the production `index.html` with:
1. Route-specific `<title>`, `<meta>`, `<link rel="canonical">`, and `<script type="application/ld+json">` tags, marked with `data-seo-ssr="1"`.
2. A lightweight semantic snapshot inside `<div id="root">` containing `<h1>`, image, and breadcrumb markers.
3. Automatically cleaned up and replaced by React 19's `createRoot()` upon client mounting.
