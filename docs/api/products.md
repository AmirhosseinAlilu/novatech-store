# Products

The public catalogue: listing, filtering, sorting, search, facets, suggestions,
popular terms, and per-user search history. Phase 5.

Every response uses the standard Shop envelope:

```json
{
  "success": true,
  "data": [],
  "meta": { "current_page": 1, "per_page": 24, "total": 120, "last_page": 5 },
  "errors": []
}
```

---

## Listing

**GET** `/api/v1/products`

The storefront's product grid — filterable, sortable, searchable, paginated.

### Query parameters

| Param | Type | Rules | Purpose |
|---|---|---|---|
| `q` | string | 2–100 chars | Search term; every word must match somewhere |
| `category` | string | slug | Category slug; includes all descendants |
| `brand` | string | comma slugs, ≤ 10 | One or more brand slugs |
| `price_min` | int | ≥ 0 | Minimum price in USD cents (product's floor) |
| `price_max` | int | ≥ 0, ≥ `price_min` | Maximum price in USD cents (product's floor) |
| `min_discount` | int | 1–99 | At least one variant must offer this % off |
| `in_stock` | bool | — | `1`/`0`/`true`/`false`; in-stock only |
| `min_rating` | int | 1–5 | Minimum average rating, in stars |
| `attr[slug]` | string | comma slugs, ≤ 20 values | Attribute filter, AND across attrs, OR within one |
| `sort` | string | enum | See Sorting below |
| `page` | int | ≥ 1 | Page number |
| `per_page` | int | 1–48, default 24 | Page size |

Unknown params are ignored. Unknown attribute slugs or values yield no matches
rather than widening the filter.

### Sorting

`sort` is validated against the `ProductSort` enum — a client can only pick one
of the cases, never a column name. `?sort=id;drop` is a 422.

| Token | Orders by |
|---|---|
| `newest` | `published_at` desc, `id` desc (default) |
| `price_asc` | `min_price_cents` asc, `id` asc |
| `price_desc` | `min_price_cents` desc, `id` desc |
| `popular` | `sales_count` desc, `rating_count` desc, `id` desc |
| `best_rated` | `rating_avg` desc, `rating_count` desc, `id` desc |
| `biggest_discount` | `max_discount_percent` desc, `id` desc |
| `relevance` | search score desc, `id` desc — only with `q`; otherwise falls back to `newest` |

`id` is always the last tiebreaker, so a page boundary can never repeat or skip
a row even when many products share a price or a date.

### Response — `data[]` is a product card

```json
{
  "id": 42,
  "name": "Samsung Galaxy S24",
  "slug": "samsung-s24",
  "short_description": "…",
  "primary_image": { "id": 7, "url": "…", "alt_text": "…" },
  "brand": { "id": 3, "name": "Samsung", "slug": "samsung" },
  "category": { "id": 12, "name": "Smartphones", "slug": "mobile" },
  "price": {
    "min_cents": 79900,
    "max_cents": 89900,
    "compare_at_min_cents": 94900,
    "discount_percent": 16,
    "has_range": true
  },
  "rating": { "average": 4.5, "count": 12 },
  "in_stock": true,
  "default_variant_id": 137
}
```

`meta` is the paginator's standard block — `current_page`, `per_page`, `total`,
`last_page` — plus the applied `sort` token.

### Rate limit

120 requests/minute per IP (`throttle:catalog`).

### Example

```
GET /api/v1/products?category=smartphones&brand=acme,zeta
    &price_min=1000000&price_max=50000000
    &attr[color]=black,blue&attr[storage]=128gb
    &sort=price_asc&page=2&per_page=12
```

---

## Facets

**GET** `/api/v1/products/filters`

The filter panel's data — which facets exist for the current result set and
how many products sit under each option. Takes the same query parameters as
`/products` so the panel always describes what the customer is looking at.

Registered before `/products/{slug}` so "filters" is never read as a slug.

### Response

```json
{
  "success": true,
  "data": {
    "price": { "min_cents": 1000, "max_cents": 250000 },
    "brands": [
      { "slug": "acme", "name": "Acme", "count": 14 }
    ],
    "in_stock": 87,
    "rating": [
      { "stars": 1, "count": 0 },
      { "stars": 2, "count": 0 },
      { "stars": 3, "count": 4 },
      { "stars": 4, "count": 18 },
      { "stars": 5, "count": 7 }
    ],
    "attributes": [
      {
        "slug": "color",
        "name": "Color",
        "type": "color",
        "unit": null,
        "values": [
          { "slug": "black", "value": "Black", "color_hex": "#111111", "count": 23 }
        ]
      }
    ]
  },
  "errors": []
}
```

Facets are built dynamically from the attributes the dictionary marked
`is_filterable` — an admin can add a whole facet section without a code change.
`count` is the number of products in the current result set carrying that value
on any active variant, ignoring the facet's own filter.

Rate limit: same as `/products` — 120/min.

---

## Detail

**GET** `/api/v1/products/{slug}`

The full product page. Only `active` products are served — a draft or an
archived slug answers **404**, so an unpublished product's numeric id tells a
stranger nothing.

### Response

Everything the card carries, plus:

```json
{
  "sku": "S24-256-BLK",
  "description": "…",
  "breadcrumbs": [{ "slug": "electronics", "name": "Electronics" }],
  "images": [{ "id": 7, "url": "…", "alt_text": "…", "is_primary": true }],
  "variants": [{
    "id": 137, "sku": "S24-256-BLK",
    "price_cents": 79900, "compare_price_cents": 94900,
    "discount_percent": 16, "in_stock": true,
    "available_quantity": 10, "low_stock": false,
    "attribute_values": [{ "slug": "black", "value": "Black", "attribute": { "slug": "color" } }]
  }],
  "options": [
    { "slug": "color", "name": "Color", "values": [{ "slug": "black", "value": "Black", "color_hex": "#111111" }] }
  ],
  "specifications": [{ "id": 20, "value": "Titanium", "attribute": { "slug": "material" } }],
  "rating_summary": {
    "average": 4.5, "count": 12,
    "distribution": { "1": 0, "2": 0, "3": 1, "4": 5, "5": 6 }
  },
  "seo": {
    "meta_title": "…", "meta_description": "…",
    "canonical_url": "…", "og_image": "…"
  },
  "weight": null, "dimensions": null,
  "published_at": "2026-01-15T08:00:00.000000Z"
}
```

`available_quantity` is deliberately capped at **10** — the UI can say "only a
few left" without advertising the real warehouse depth.

---

## Related products

**GET** `/api/v1/products/{slug}/related`

Other products in the same category, capped at 12, the product itself excluded.
The "customers also looked at" strip on a detail page.

Response is a `data[]` of product cards — the same shape as the listing.

---

## Category products

**GET** `/api/v1/categories/{slug}/products`

The category landing page — the same filterable grid as `/products`, with the
category forced from the URL. A `?category=` param the request also sent is
ignored; the path segment wins so the URL stays canonical.

---

## Search suggestions

**GET** `/api/v1/search/suggestions?q=`

The search box's autocomplete — a short, shaped payload for the dropdown.

### Query parameters

| Param | Rules |
|---|---|
| `q` | 2–100 chars, required |

### Response

```json
{
  "success": true,
  "data": {
    "products": [
      { "id": 42, "name": "Samsung Smartphone", "slug": "samsung-s24", "image_url": "…" }
    ],
    "taxonomy": [
      { "kind": "brand", "id": 3, "name": "Samsung", "slug": "samsung" },
      { "kind": "category", "id": 12, "name": "Smartphones", "slug": "mobile" }
    ],
    "popular": ["Samsung", "Smartwatch"]
  },
  "errors": []
}
```

Caps: 5 products, 6 taxonomy rows, 5 popular terms — a suggestion list, not a
results page.

Rate limit: 90 requests/minute per IP (`throttle:suggestions`).

---

## Popular searches

**GET** `/api/v1/search/popular`

The storewide top terms — the "trending searches" strip.

Response is `data[]` of `{ "term": "…", "searches_count": 12 }`, top 10,
ordered by count.

Cached for the configured TTL under the search cache version; the logging job
bumps the version when it writes so the list cannot serve a stale leaderboard.

---

## Search history

**GET** `/api/v1/search/history`
**DELETE** `/api/v1/search/history/{id}`
**DELETE** `/api/v1/search/history`

The signed-in user's recent searches, newest first, capped at 10. A guest has
no history — these routes are behind `auth:sanctum`.

`DELETE /{id}` forgets one entry. An id that belongs to another user answers
**404**, not 403 — a customer probing ids learns nothing about which entries
exist for someone else.

`DELETE /` (no id) clears the caller's whole history.

Rate limit: 60 requests/minute per user (`throttle:search-history`).

---

## Search and caching

The search engine is the `ProductSearchEngine` contract — a
`DatabaseProductSearchEngine` answers LIKE queries for the catalogue's current
size, and a real index (Meilisearch, Elasticsearch) replaces it by implementing
the same interface and rebinding the binding in `SearchServiceProvider`.

Listing results are cached under a `catalog:v{n}:` key — `n` bumps on any
catalogue write, so a stale page cannot outlive a price or a slug change.
Search queries (`q` set) are deliberately uncached: a term has unbounded
variety, and the cache would fill with one-hit entries instead of paying off.
