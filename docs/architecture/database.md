# Database architecture

## Platform

- MySQL 8
- Engine: InnoDB — foreign keys and transactions depend on it
- Charset/collation: `utf8mb4` / `utf8mb4_unicode_ci`
- Foreign keys enabled, with an explicit `on delete` on every one of them
- Money: **BIGINT UNSIGNED integer USD cents**, named `*_cents` — never a float, never a decimal

The Phase 1 draft of this page left the collation open ("or utf8mb4_0900_ai_ci if we standardize on MySQL 8 defaults in Phase 2"). Phase 2 settled it: `utf8mb4_unicode_ci`, the Laravel default, kept deliberately so a table created by hand and a table created by a migration agree. Do not switch one without the other.

## Core idea

The purchasable unit is **`product_variants`**. Inventory and cart/order lines attach to variants. Products group marketing content, images, and category/brand. A product carries **no** `sku`, `price_cents`, or `stock` column — see [ADR-004](../decisions/ADR-004-product-variant-model.md).

## Entities

### Identity and access

- `users` — includes a `role` string column (`customer` / `admin` / `support`), added in Phase 3
- `addresses` (user-owned) — created in Phase 9, see Checkout
- `permissions`, `permission_user` — created in Phase 11; a named-permission layer on top of `role` for staff jobs finer than "is admin" (e.g. `reviews.moderate`, `questions.answer`). Composite PK on the pivot; both FKs cascade
- `audit_logs` — created in Phase 11; append-only record of staff mutations (`action`, `entity_type` + `entity_id`, `metadata` JSON, `ip_hash`). `created_at` only — a log entry is never updated. `user_id` goes `NULL` rather than vanish with the account

**Phase 3 conflict, resolved.** This document originally listed `roles`, `permissions`, and their pivots as the Phase 3 deliverable ("Spatie or equivalent"). The Phase 3 brief forbids building a full RBAC or permissions-management system, and no endpoint needs one yet. The simplest implementation that fits the architecture won: one `role` column backed by the `UserRole` enum, no permission tables. Adding a case is a code change, not a migration. If an endpoint ever needs finer granularity than "holds this role", that is the point to revisit this — see [ADR-010](../decisions/ADR-010-role-model.md). Phase 11 was that point: `permissions` + `permission_user` now exist, but only for staff jobs (`reviews.moderate`, `questions.answer`) — `role` is still what decides customer vs. admin.

### Catalog — created in Phase 4

| Table | Columns that matter | Notes |
|-------|--------------------|-------|
| `categories` | `parent_id` (nullable, self-FK), `name`, `slug` unique, `description`, `is_active`, `sort_order`, soft deletes | Tree by `parent_id`. Depth capped at `config('catalog.max_category_depth')` (32) by the cycle guard, not by the schema |
| `brands` | `name`, `slug` unique, `description`, `logo_path`, `website_url`, `is_active`, `sort_order`, soft deletes | `logo_path` is a storage key, never a URL, and is never settable from a request body |
| `attributes` | `name`, `slug` unique, `type` (`variant`/`descriptive`), `unit`, `is_filterable`, `sort_order`, soft deletes | The dictionary. `type` decides whether an attribute splits a product into SKUs or merely describes it — see [ADR-011](../decisions/ADR-011-catalog-attribute-model.md) |
| `attribute_values` | `attribute_id` (FK, cascade), `value`, `slug` | **Hard deletes.** Unique on (`attribute_id`, `value`) *and* (`attribute_id`, `slug`) — the scoping is what lets "M" exist under both Size and Fit |
| `products` | `brand_id` (nullable, FK), `name`, `slug` unique, `short_description` (500), `description`, `status` (`draft`/`active`/`archived`), `is_featured`, soft deletes | Publication state. Public endpoints serve `active` only |
| `category_product` | `product_id` (FK, cascade), `category_id` (FK, **restrict**) | Unique on the pair. A product may sit in several categories |
| `product_attribute` | `product_id` (FK, cascade), `attribute_id` (FK, **restrict**) | The axes a product varies along — a *declaration*, not an assignment of values |
| `product_variants` | `product_id` (FK, cascade), `sku` (100) unique, `barcode` (64) unique nullable, `name`, `price_cents` (BIGINT UNSIGNED), `compare_price_cents` (nullable), `is_default`, `is_active`, soft deletes | The sellable unit |
| `variant_attribute_values` | `product_variant_id` (FK, cascade), `attribute_value_id` (FK, **restrict**) | What makes one variant different from its sibling |
| `product_attribute_values` | `product_id` (FK, cascade), `attribute_value_id` (FK, **restrict**) | Descriptive specs: Material: Cotton. Separate from `product_attribute`, which only declares axes |
| `product_images` | `product_id` (FK, cascade), `variant_id` (nullable FK, set null), `path`, `disk`, `alt_text`, `mime`, `width`, `height`, `size_bytes`, `position`, `is_primary`, soft deletes | `variant_id` null means the product gallery. Bytes live on a filesystem disk; **no image content is stored in a column** |

Two relationships are easy to confuse and are worth stating plainly:

- `product_attribute` **declares** that a product varies by Size. `variant_attribute_values` is where an individual variant actually picks `M`. A product can declare an axis before any variant uses it.
- `product_attribute_values` (specs) and `variant_attribute_values` (axes) are separate tables because one value means different things in each, and `AttributeType` is what decides which side a value is allowed onto.

Indexes exist for the queries the API actually runs, not on spec: (`parent_id`, `sort_order`) and `is_active` on categories; `is_active` on brands; `type` on attributes; (`status`, `is_featured`) and (`status`, `brand_id`) on products; (`product_id`, `is_active`) and `is_default` on variants; (`product_id`, `position`) and (`variant_id`, `position`) on images; plus the leftmost column of every foreign key. The long composite unique on `variant_attribute_values` is named `variant_value_unique` by hand because Laravel's generated name would be 68 characters and MySQL caps identifiers at 64.

### Inventory — created in Phase 9

- `product_variants.reserved` — the hold counter; `available = stock − reserved`
- `inventory_transactions` — the append-only ledger of every `reserve | release | commit | restock` with before/after figures and the `UNIQUE(order_item_id, type)` guard. `CHECK (reserved <= stock)` on `product_variants` is the last line of defence.

### Shopping — created in Phase 8

- `carts`
- `cart_items` (`variant_id`, qty)
- `wishlists`, `wishlist_items`

### Checkout — created in Phase 9

- `provinces`, `cities` — the two-level address selector
- `addresses` (soft deletes, `(user_id, is_default)` index)
- `shipping_methods` + `province_shipping_method` (no pivot rows = serves everywhere)
- `coupons` + `coupon_product` + `coupon_category` — product/category restrictions
- `coupon_usages` — one row per order's claim; `released_at IS NULL` is what counts toward limits
- `orders` — `number` unique, `UNIQUE(user_id, idempotency_key)`, address/shipping/customer snapshots, `expires_at`, `request_hash`
- `order_items` — variant id + full price/name/sku/attribute snapshots
- `order_status_histories` — from/to, actor, note, meta; `created_at` only, no `updated_at`
- `payments` — unique `reference`, `gateway_reference`, `requires_refund`
- `payment_transactions` — the gateway's log (initiate/callback); `created_at` only

### Orders and fulfillment — created in Phase 10

- `notifications` — Laravel's own `notifications` table with an extra `(notifiable_type, notifiable_id, read_at, created_at)` index for the unread-count query the bell icon polls
- `shipments` — one per order: `provider`, `tracking_code`, `status`, `shipped_at`, `delivered_at`
- `refunds` — **not created** (payment rows carry `requires_refund` until Phase 12)

### Customer content — created in Phase 11

| Table | Columns that matter | Notes |
|-------|--------------------|-------|
| `reviews` | `product_id` (FK, cascade), `user_id` (FK, cascade), `order_id` (nullable FK, **set null** — purchase evidence survives order deletion), `rating` (1–5, `CHECK`), `title`, `body`, `status`, `is_verified_purchase`, `revision`, `moderated_by`/`moderated_at`/`moderation_reason`/`moderation_note`, `approved_at` | `UNIQUE(user_id, product_id)` — one review per user per product, edits go through `revision++`. `moderation_reason` is a code; `moderation_note` never leaves admin |
| `review_images` | `review_id` (FK, cascade), `path`, `thumb_path`, `width`, `height`, `sort_order` | Storage keys only. Byte content lives on disk, re-encoded at upload |
| `questions` | `product_id` (FK, cascade), `user_id` (FK, cascade), `body`, `body_hash` (CHAR(40), sha1 of sanitized body), `status`, `moderated_*`, `answered_at` | `UNIQUE(user_id, product_id, body_hash)` — reposting the same question is rejected at the index, not the form |
| `answers` | `question_id` (FK, cascade), `user_id` (FK, cascade), `body` | Staff answers. `answered_at` on the question is what the public list filters on |
| `audit_logs` | see Identity and access | Written by `AuditLogger`, never updated |
| `permissions`, `permission_user` | see Identity and access | Named staff permissions, composite-PK pivot |

### CMS — not created

- `content_pages`
- `blog_posts`

## Important relationships

```text
categories 1—* categories            (parent_id, self-referencing)
products *—* categories              (category_product)
brands 1—* products                  (nullable, ON DELETE SET NULL)
products *—* attributes              (product_attribute: the declared axes)
products *—* attribute_values        (product_attribute_values: descriptive specs)
products 1—* product_variants
product_variants *—* attribute_values (variant_attribute_values: what defines the SKU)
products 1—* product_images
product_variants 1—* product_images  (nullable: a variant's own gallery)
attributes 1—* attribute_values

product_variants 1—* inventory_transactions
cart_items *—1 product_variants
order_items *—1 product_variants   (plus snapshots)
orders 1—* payments
orders 1—* order_status_histories
orders 1—1 shipments
users 1—* addresses
users 1—* orders
products 1—* reviews
products 1—* questions
reviews 1—* review_images
questions 1—* answers
orders 1—* reviews              (nullable: purchase evidence)
users 1—* audit_logs            (nullable: log survives account deletion)
users *—* permissions           (permission_user)
```

## Deletion behavior

Every foreign key states its rule. There is no default and nothing relies on one:

| Relationship | Rule | Why |
|--------------|------|-----|
| `categories.parent_id` → `categories` | `SET NULL` | Deleting a parent detaches its children; it never deletes a subtree |
| `products.brand_id` → `brands` | `SET NULL` | A brand is a label, not an owner. Deleting one leaves the product brandless, not gone |
| `product_variants.product_id` → `products` | `CASCADE` | Variants have no meaning without their product |
| `product_images.product_id` → `products` | `CASCADE` | Same |
| `product_images.variant_id` → `product_variants` | `SET NULL` | An image outlives the variant it was filed under and reads as a product image |
| `attribute_values.attribute_id` → `attributes` | `CASCADE` | The dictionary's values belong to their definition |
| `*.product_id` → `products` (pivots) | `CASCADE` | Pivot rows are the relationship itself |
| `category_product.category_id` → `categories` | `RESTRICT` | A category holding products cannot be deleted — no silent un-filing |
| `product_attribute.attribute_id` → `attributes` | `RESTRICT` | A declared axis cannot vanish from under a product |
| `variant_attribute_values.attribute_value_id` → `attribute_values` | `RESTRICT` | A value in use cannot be removed |
| `product_attribute_values.attribute_value_id` → `attribute_values` | `RESTRICT` | Same |

`RESTRICT` is the second line of defence, not the first: the Actions refuse the same operations with a `422` that names the field, so an admin gets a message rather than a constraint violation. The constraint is what holds if anything ever writes without going through an Action.

## Soft deletes

| Soft-deleted | Hard-deleted |
|--------------|--------------|
| `categories`, `brands`, `attributes`, `products`, `product_variants`, `product_images` | `attribute_values`, and every pivot table |

Catalog rows are recoverable because they are content — a product taken down by mistake should come back with its id and its images intact. The attribute dictionary is configuration, not history, which is why a value is really deleted.

Two consequences that are not obvious:

- **A soft-deleted row still holds its unique key.** `categories.slug`, `brands.slug`, `attributes.slug`, `products.slug` and `product_variants.sku` are reserved until the row is purged, because MySQL's unique index knows nothing about `deleted_at`. The validation rules are written to match the index rather than to be friendlier than it — see `Slug::uniqueRule()`. A released slug would have surfaced as a `1062` and a `500`.
- **A soft-deleted variant still counts as using its attribute values.** The guards in `DeleteAttribute` and `DeleteAttributeValue` read the pivot tables directly, so restoring a variant cannot land on a value that was quietly deleted in the meantime.

## Migrations that exist today

| Migration | Creates |
|-----------|---------|
| `0001_01_01_000000_create_users_table` | `users`, `password_reset_tokens`, `sessions` |
| `0001_01_01_000001_create_cache_table` | `cache`, `cache_locks` |
| `0001_01_01_000002_create_jobs_table` | `jobs`, `job_batches`, `failed_jobs` |
| `2026_10_11_094231_create_personal_access_tokens_table` | `personal_access_tokens` (Sanctum; unused until a token client exists) |
| `2026_10_13_000000_add_role_to_users_table` | `users.role` — `string(20)`, default `customer`, indexed |
| `2026_10_14_000100_create_categories_table` | `categories` |
| `2026_10_14_000200_create_brands_table` | `brands` |
| `2026_10_14_000300_create_attributes_table` | `attributes` |
| `2026_10_14_000400_create_attribute_values_table` | `attribute_values` |
| `2026_10_14_000500_create_products_table` | `products` |
| `2026_10_14_000600_create_category_product_table` | `category_product` |
| `2026_10_14_000700_create_product_attribute_table` | `product_attribute` |
| `2026_10_14_000800_create_product_variants_table` | `product_variants` |
| `2026_10_14_000900_create_variant_attribute_values_table` | `variant_attribute_values` |
| `2026_10_14_001000_create_product_attribute_values_table` | `product_attribute_values` |
| `2026_10_14_001100_create_product_images_table` | `product_images` |
| `2026_10_17_000100_create_carts_table` | `carts` |
| `2026_10_17_000200_create_cart_items_table` | `cart_items` |
| `2026_10_17_000300_create_wishlists_table` | `wishlists` |
| `2026_10_17_000400_create_wishlist_items_table` | `wishlist_items` |
| `2026_10_17_000500_add_stock_to_product_variants_table` | `product_variants.stock` |
| `2026_10_18_000100_create_provinces_table` | `provinces` |
| `2026_10_18_000200_create_cities_table` | `cities` |
| `2026_10_18_000300_create_addresses_table` | `addresses` |
| `2026_10_18_000400_create_shipping_methods_table` | `shipping_methods`, `province_shipping_method` |
| `2026_10_18_000500_create_coupons_table` | `coupons`, `coupon_product`, `coupon_category` |
| `2026_10_18_000700_create_orders_table` | `orders` |
| `2026_10_18_000800_create_order_items_table` | `order_items` |
| `2026_10_18_000900_create_order_status_histories_table` | `order_status_histories` |
| `2026_10_18_001000_create_payments_table` | `payments` |
| `2026_10_18_001100_create_payment_transactions_table` | `payment_transactions` |
| `2026_10_18_001200_create_coupon_usages_table` | `coupon_usages` |
| `2026_10_18_001300_create_inventory_transactions_table` | `inventory_transactions` |
| `2026_10_18_001400_add_reserved_to_product_variants_table` | `product_variants.reserved` + `CHECK (reserved <= stock)` |
| `2026_10_18_001500_create_notifications_table` | `notifications` + unread-count index |
| `2026_10_18_001600_create_shipments_table` | `shipments` |
| `2026_10_19_000100_create_reviews_table` | `reviews` + `CHECK (rating BETWEEN 1 AND 5)` |
| `2026_10_19_000200_create_review_images_table` | `review_images` |
| `2026_10_19_000300_create_questions_table` | `questions` |
| `2026_10_19_000400_create_answers_table` | `answers` |
| `2026_10_19_000500_create_audit_logs_table` | `audit_logs` |
| `2026_10_19_000600_create_permissions_tables` | `permissions`, `permission_user` |

Every Phase 4+ migration is additive. None of them alters or drops a table that already existed.

```bash
php artisan migrate           # development database: shop
php artisan migrate:status    # what has run
```

`migrate:fresh` and `migrate:rollback` are **not** part of the Phase 4 workflow: they wipe or half-revert a database that holds work. The tests get their own schema (`shop_testing`) and manage it themselves; a development database is only ever migrated forward.

There is no separate `roles` table, and no soft deletes on `users` yet.

## Schema tests

`tests/Feature/DatabaseCatalogSchemaTest.php` asserts the above against MySQL's own `information_schema` rather than against the migration files, so a migration that silently loses a constraint fails even though its source still reads correctly. It covers the engine, the collation, the absence of decimal columns, the unique constraints, every `on delete` rule, which tables soft-delete, the 64-character index-name cap, the presence of each documented index, and that no two indexes cover the same column list.

## Dates

Store UTC/Gregorian `created_at` / `updated_at`. Regional display formatting is UI-only. `APP_TIMEZONE=UTC` — see `docs/architecture/backend.md`.

See [ADR-004](../decisions/ADR-004-product-variant-model.md), [ADR-005](../decisions/ADR-005-money-in-cents.md) and [ADR-011](../decisions/ADR-011-catalog-attribute-model.md).
