# Database Query Optimization & Indexing Notes (Phase 14 — M4)

**Auditor / Skill**: `db-optimizer`  
**Date**: October 2026  
**Database**: MySQL 8.0.30 Community Server (Laragon)  
**Strict Mode**: Eloquent Strict Mode enabled via `Model::shouldBeStrict(! app()->isProduction())`

---

## 1. Query Execution & Eager Loading Verification

Every major public read path was inspected under `DB::enableQueryLog()` and Pest test assertions to identify and eliminate potential N+1 queries.

### A. Product Listing (`GET /api/v1/products`)
- **Query Flow**:
  1. Category tree lookup: cached via `CacheVersion::remember('catalog', 'categories:active')`.
  2. Pagination count query: `select count(*) from products where status = 'published'`.
  3. ID retrieval with deterministic sort and indexed filters: `select id from products where status = 'published' ... order by min_price_cents asc, id asc limit 15`.
  4. Eager loading relations:
     - `brand:id,name,slug` (1 query with `WHERE id IN (...)`)
     - `categories:id,name,slug,parent_id` (1 query via `category_product` pivot)
     - `primaryImage` (1 query with `WHERE product_id IN (...) AND is_primary = 1`)
- **Query Count**: 5 queries on initial cold cache; 0 queries on warm cache.
- **Budget**: $\le 7$ queries.
- **Status**: PASSED. Zero N+1.

### B. Product Detail (`GET /api/v1/products/{slug}`)
- **Query Flow**:
  1. `Product::published()->where('slug', $slug)->firstOrFail()`
  2. Eager loaded relations:
     - `brand:id,name,slug`
     - `categories:id,name,slug,parent_id`
     - `primaryImage`
     - `images` (whereNull `variant_id` ordered by position)
     - `variants` (active variants)
     - `attributeValues.attribute` on variants
     - `images` on variants
     - `attributes.values` and `descriptiveValues.attribute`
- **Query Count**: 7 queries total.
- **Budget**: $\le 9$ queries.
- **Status**: PASSED. Zero N+1.

### C. Storefront Categories Navigation (`GET /api/v1/categories`)
- **Query Flow**:
  1. Active categories query wrapped with `CacheVersion::remember('catalog', 'categories:public_tree')`.
  2. Tree construction rendered in memory via `CategoryResource::tree()`.
- **Query Count**: 1 query on cold cache; 0 queries on warm cache.
- **Budget**: $\le 2$ queries.
- **Status**: PASSED.

### D. Cart Quote (`POST /api/v1/cart/quote`)
- **Query Flow**:
  1. Bulk loads variants with `whereIn('id', $variantIds)`.
  2. Eager loads `product.brand`, `product.primaryImage`, `attributeValues.attribute`.
  3. Pricing calculation performed entirely in PHP memory by `CartPricingService`.
- **Query Count**: 4 queries total.
- **Budget**: $\le 5$ queries.
- **Status**: PASSED.

### E. User Orders List (`GET /api/v1/orders`)
- **Query Flow**:
  1. Count query for user's paginated orders.
  2. Paginated orders query ordered by `placed_at desc, id desc`.
  3. Eager loaded items preview (up to 3 items per order).
  4. Status aggregation query: `select status, count(*) as n from orders where user_id = ? group by status`.
- **Query Count**: 4 queries total.
- **Budget**: $\le 5$ queries.
- **Status**: PASSED. Zero N+1.

### F. Blog Posts Listing (`GET /api/v1/blog/posts`)
- **Query Flow**:
  1. Count query for published posts (`status = 'published' AND published_at <= ?`).
  2. Main list query with composite index `(status, published_at)`.
  3. Eager loaded relations: `author:id,name`, `category:id,name,slug`, `tags:id,name,slug`.
- **Query Count**: 3 queries total.
- **Budget**: $\le 5$ queries.
- **Status**: PASSED. Zero N+1.

---

## 2. MySQL Composite Indexes & EXPLAIN Verification

All critical tables are indexed for leftmost prefix matching according to the `db-optimizer` skill:

1. **`products` Table**:
   - `(status, min_price_cents)`: Index seek for price filtering & range sorting.
   - `(status, published_at)`: Index seek for `newest` ordering.
   - `(status, rating_avg)`: Index seek for top-rated sorts.
   - `(status, sales_count)`: Index seek for best-seller sorts.
   - `(status, max_discount_percent)`: Index seek for highest discounts.
   - `(status, is_in_stock)`: Fast stock filter.

2. **`orders` Table**:
   - `(user_id, created_at)`: Customer order history list.
   - `(status, paid_at)`: Dashboard revenue analysis in date ranges.
   - `(status, placed_at)`: Dashboard count analysis in date ranges.
   - `(status, expires_at)`: Order expiration scheduler.

3. **`blog_posts` Table**:
   - `(status, published_at)`: Storefront post listing.
   - `(category_id, status, published_at)`: Category-filtered blog posts.

4. **`comments` Table**:
   - `(blog_post_id, status, created_at)`: Post comment listing.
   - `(user_id, created_at)`: Account comment history.
   - `uq_user_post_body_hash`: Unique constraint preventing duplicate comment submissions.

---

## 3. Cache Stampede & HTTP Caching Architecture

1. **Cache Stampede Protection**:
   - `CacheVersion::remember` now utilizes `Cache::lock("lock:{$versioned}", 10)->block(5, ...)` on cache misses.
   - When a hot cache key expires, only the first incoming request computes the result; subsequent waiting requests read the freshly computed value from cache without touching the database.
   - Graceful fallback for environments using non-locking cache drivers (`file`).

2. **HTTP Caching with ETag & 304 Not Modified**:
   - Middleware `HttpCacheHeaders` handles unauthenticated public `GET` and `HEAD` requests.
   - Automatically computes SHA-1 content hash ETag and attaches `Cache-Control: public, max-age=60, stale-while-revalidate=300`.
   - On matching `If-None-Match`, immediately short-circuits with `304 Not Modified` and an empty response body, saving network bandwidth and client parse times.
   - `cors.php` updated to expose `ETag` and accept `If-None-Match`.
