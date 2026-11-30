# Search Security Architecture & Least Privilege

This document outlines the security controls, key isolation protocols, and credential redactions implemented for search infrastructure.

## 1. Principle of Least Privilege: Dual Scoped Keys

Meilisearch provides a master key that can delete all indexes, modify keys, and inspect all payloads. In this project:
- **Master Key**: Used **strictly** once during initialization by `php artisan search:provision` to create two scoped keys. The master key is never stored in `backend/.env` or committed to source control.
- **Search Key**:
  - Actions: `search`, `documents.get`
  - Indexes: `[shop_production_*]`
  - Expires: Never (or rotated per policy)
  - Purpose: Query path and autocomplete.
- **Admin Key**:
  - Actions: `documents.add`, `documents.delete`, `settings.get`, `settings.update`, `indexes.swap`, `tasks.get`
  - Indexes: `[shop_production_*]`
  - Purpose: Scheduled outbox sync worker and reindex operations.

## 2. Production Environment Guard (`EnvCheckCommand`)

The `php artisan env:check` command verifies:
1. `MEILISEARCH_MASTER_KEY` / `MEILI_MASTER_KEY` is **NOT** present in `backend/.env`. If found in production, the build fails immediately.
2. `MEILI_SEARCH_KEY` is at least 16 characters.
3. `MEILI_ADMIN_KEY` is at least 16 characters.
4. `MEILI_HOST` does not use insecure unencrypted HTTP over public IP addresses.

## 3. Key Redaction in Logs & Exceptions (`MeiliClient`)

All network exceptions and logs produced by `App\Services\Search\MeiliClient` pass through `redact()`:
- Replaces occurrences of `MEILI_SEARCH_KEY` and `MEILI_ADMIN_KEY` with `[REDACTED_SEARCH_KEY]` and `[REDACTED_ADMIN_KEY]`.
- Strips `Authorization: Bearer ...` headers from debug traces.
- Prevents leaking API credentials into Sentry, Telescope, or standard error logs.

## 4. API Authorization Gates

- `/api/v1/products` (Storefront query): Publicly accessible, but **never** exposes internal engine information (`meta.search_engine` is `null` for guests).
- `/api/v1/admin/search/status`, `/runs`, `/analytics`: Requires authenticated staff with permission `search.view`.
- `/api/v1/admin/search/settings`, `/verify`, `/synonyms`: Requires permission `search.manage`.
- `/api/v1/admin/search/reindex`: Requires permission `search.reindex`.
