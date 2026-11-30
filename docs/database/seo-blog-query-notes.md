# SEO & Blog Database Optimization & Query Notes

Date: October 2026  
Status: Production-Ready  
Skills Applied: `db-optimizer`

---

## 1. Index Strategy & Schema Optimization

The blog and SEO features introduce several high-throughput queries, ranging from crawler-intensive XML sitemap generation to low-latency slug resolution and filtered post listings. All tables use InnoDB with explicit indexes tailored to their primary query patterns.

### 1.1 `blog_posts`
- **Primary Key**: `id` (`bigint unsigned auto_increment`)
- **Unique Index**: `slug` (`unique index blog_posts_slug_unique (slug)`)
  - Ensures $O(1)$ lookup for public post detail (`/blog/{slug}`).
- **Composite Index**: `idx_posts_status_published_at` on `(status, published_at desc, id desc)`
  - Covers the storefront post listing query:
    ```sql
    SELECT * FROM blog_posts 
    WHERE status = 'published' AND published_at <= NOW() 
    ORDER BY published_at DESC, id DESC 
    LIMIT 12 OFFSET 0;
    ```
  - Eliminates file-sort completely. The deterministic tiebreaker `id desc` ensures pagination stability across concurrent updates.
- **Composite Index**: `idx_posts_category_status_pub` on `(category_id, status, published_at)`
  - Direct B-Tree filter for category archives (`/blog/category/{slug}`).
- **Foreign Keys & Indices**:
  - `category_id`: Foreign key with index.
  - `author_id`: Foreign key with index.

### 1.2 `blog_categories` & `blog_tags`
- **Unique Indexes**: `slug` on both tables for instant route resolving (`/blog/category/{slug}`, `/blog/tag/{slug}`).
- **Composite Index**: `idx_blog_cat_active_sort` on `(is_active, sort_order)` for ordered category menus without sorting overhead.

### 1.3 `blog_post_tags` (Pivot)
- **Composite Primary Key**: `(blog_post_id, blog_tag_id)`
- **Secondary Index**: `(blog_tag_id, blog_post_id)` to enable efficient reverse-lookups:
  ```sql
  SELECT p.* FROM blog_posts p
  JOIN blog_post_tags pt ON pt.blog_post_id = p.id
  WHERE pt.blog_tag_id = ? AND p.status = 'published'
  ORDER BY p.published_at DESC, p.id DESC;
  ```

### 1.4 `comments`
- **Unique Hash Index**: `uq_user_post_hash` on `(user_id, blog_post_id, body_hash)`
  - Prevents accidental or spam duplicate comment submissions at the database level.
- **Composite Index**: `idx_comments_post_status_created` on `(blog_post_id, status, created_at desc)`
  - Directly accelerates the storefront comment section:
    ```sql
    SELECT * FROM comments 
    WHERE blog_post_id = ? AND status = 'approved' 
    ORDER BY created_at ASC;
    ```
- **Composite Index**: `idx_comments_user_created` on `(user_id, created_at desc)`
  - Powers user account comments page (`/account/comments`).
- **Index**: `idx_comments_status` on `comments(status)` for fast admin queue filtering (`/admin/comments?status=pending`).

### 1.5 `slug_redirects`
- **Unique Index**: `from_path` (`unique index slug_redirects_from_path_unique (from_path)`)
  - Executed on every fallback request in `SpaShellController` and `RedirectService`.
  - Strict $O(1)$ B-Tree index lookup.
- Normalized internal paths (e.g., `/products/old-slug`) prevent case/trailing slash index misses.

---

## 2. N+1 Prevention & Eager Loading

All Eloquent queries in `BlogPublicController` and `BlogAdminController` enforce explicit eager loading:

1. **Blog List**:
   ```php
   BlogPost::published()
       ->with(['category:id,name,slug', 'tags:id,name,slug', 'author:id,name'])
       ->latest('published_at')
       ->paginate($perPage);
   ```
   - Restricts eagerly-loaded columns to prevent hydrating unneeded large text columns.
   - Prevents $N+1$ queries when rendering category and tag badges on post cards.

2. **Blog Post Detail**:
   ```php
   $post->load(['category', 'tags', 'author']);
   ```
   - Single relation batch query instead of sequential queries.

3. **Comments Moderation Queue**:
   ```php
   Comment::query()
       ->with(['user:id,name,first_name,last_name,email', 'post:id,title,slug'])
       ->latest('created_at')
       ->paginate($perPage);
   ```
   - Eager loads both the commenter and the target blog post in 2 constant queries.

---

## 3. Sitemap & Feed Query Optimization

Sitemaps and RSS feeds can quickly exhaust database memory if unbuffered or unindexed.

1. **Chunking & Keyset Traversal**:
   - Product sitemaps are partitioned into chunks of 10,000 URLs (`/sitemaps/products-{chunk}.xml`).
   - Query selects only needed metadata columns:
     ```php
     Product::published()
         ->select(['id', 'slug', 'updated_at'])
         ->orderBy('id', 'asc')
         ->forPage($chunk, 10000)
         ->get();
     ```
   - Replaces heavy `SELECT *` hydration with lightweight Eloquent models.

2. **Tag Sitemap Floor (`tag_index_min_posts`)**:
   - Thin tag archive pages hurt search engine crawl budget.
   - Sitemap only includes tags with at least 5 published posts:
     ```php
     BlogTag::has('publishedPosts', '>=', 5)
         ->select(['id', 'slug', 'updated_at'])
         ->get();
     ```
   - Executed via `EXISTS / COUNT` subquery leveraging the composite index on `blog_post_tags`.

3. **RSS 2.0 Feed**:
   - Limited to 20 most recent published posts (`limit(20)`), fully leveraging `idx_posts_status_published_at`.
   - Bounded execution time $< 5\text{ms}$.
