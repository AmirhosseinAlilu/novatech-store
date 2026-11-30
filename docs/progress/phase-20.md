# Phase 20 — Search Upgrade (Meilisearch, Hybrid with Database) Progress

**Branch**: `feat/phase-20-search`  
**Started**: 2026-10-29  
**Status**: COMPLETED  

---

## 1. Skills Evidence Table

| Skill | Verified Status | Location / Point of Use | Evidence / Purpose |
| :--- | :--- | :--- | :--- |
| `task-observer` | FOUND | Progress tracking (`docs/progress/phase-20.md`) | Monitoring milestone execution, recording audit findings, state transitions, and verifications |
| `git-workflow` | FOUND | Branch `feat/phase-20-search` | Atomic conventional commits, explicit path staging, clean branch management |
| `laravel-tdd` | FOUND | `backend/tests/Feature/Search/`, `backend/tests/Unit/Search/` | Failing Pest tests written FIRST before client, builders, services, commands |
| `db-optimizer` | FOUND | Outbox schema, indexes, document queries, candidate hydration | Concurrency leases, compare-and-delete, candidate limit (1000), `FIELD()` ordering, N+1 budgets |
| `rest-api-expert` | FOUND | `/api/v1/admin/search/*`, listing `meta` additions | RESTful endpoints, error envelopes, health payloads, permission gates |
| `ui-ux-pro-max` | FOUND | `/admin/search` UI (Status, Synonyms, Analytics) | Tabbed management interface, accessible data tables, kill-switch dialogs, RTL styling |
| `emil-kowalski-ui` | FOUND | Modals, confirmation dialogs, toasts | Restrained spring transitions, subtle feedback, `prefers-reduced-motion` compliance |

---

## 2. Baseline Audit Findings

1. **`ProductSearchEngine` Contract (`App\Contracts\ProductSearchEngine`)**:
   - `search(string $term, int $limit = 1000): array` — returns ranked product IDs list.
   - `suggestProducts(string $term, int $limit = 5): array` — returns top product IDs.
   - `suggestTaxonomy(string $term, int $limit = 6): Collection` — returns brand and category suggestions.
   - `supportsRelevance(string $term): bool` — returns boolean whether relevance score is produced.
   - Caller sites: `ListProducts` (applies `whereIn('products.id', $ids)` and relevance ordering), `ListProductFacets` (scopes facets to candidate IDs), `GetSearchSuggestions` (merges products, taxonomy, and popular terms).

2. **Database Engine Fallback & Authority**:
   - The database remains 100% authoritative for publication status, live price, stock, discounts, and facets.
   - Meilisearch is only used to compute ranked candidate IDs ($N \le 1000$).
   - Stale or poisoned index cannot leak unpublished/deleted products or incorrect pricing/stock.

3. **Catalog Aggregate Refresh Triggers**:
   - `ProductAggregateService::refresh(Product $product)` recalculates min/max prices, discounts, stock, and published dates.
   - We will hook outbox enqueuing into `ProductAggregateService::refresh` as well as entity lifecycle events (Product, Variant, Brand, Category, Attribute, Synonyms).

4. **Search Logging & Privacy Guard**:
   - `LogSearchTerm` job writes to `search_terms` and `search_histories`.
   - We will introduce `SearchQueryPrivacyFilter` to prevent logging terms containing $\ge 8$ consecutive digits, `@`, card numbers, bank IBANs (`IR...`), $> 60$ characters, or $> 8$ words.
   - Extend `search_terms` with `zero_results_count` and `last_results_count`.
   - Create `search_term_daily` table for analytics aggregated per display day (`APP_DISPLAY_TIMEZONE`).

5. **Permissions & System Settings**:
   - Permissions seeded: `search.view`, `search.manage`, `search.reindex`.
   - Settings allowlist: `search.meilisearch_enabled` boolean kill switch in `SettingService`.

---

## 3. Milestone Checklist

- [x] **M0 — Foundation: Config, Client, Keys, Document Builder, Schema**
  - [x] Configuration `config/search.php` & settings allow-list `search.meilisearch_enabled`.
  - [x] Permissions `search.view`, `search.manage`, `search.reindex` in `AdminPermissions` and role bundles.
  - [x] `MeiliClient` over Laravel HTTP client with typed exceptions and strict key redaction.
  - [x] Provisioning command `search:provision` creating search-scoped and admin-scoped keys.
  - [x] `env:check` rules for host safety, key lengths, and master key prohibition in runtime env.
  - [x] Migrations: `search_index_outbox`, `search_synonyms`, `search_runs`, `search_term_daily`, and `search_terms` extensions.
  - [x] Builders: `ProductSearchDocumentBuilder`, `CategorySearchDocumentBuilder`, `BrandSearchDocumentBuilder`, `SearchSettingsBuilder`, `SynonymMapBuilder`.
  - [x] Comprehensive unit tests with `Http::fake` and builders assertions (27 tests passing).

- [x] **M1 — Indexing Pipeline (Outbox, Reindex, Verify)**
  - [x] Outbox triggers on Product, Variant, Brand, Category, Attribute, Synonyms lifecycle.
  - [x] Scheduled `search:sync` command with concurrency leases, compare-and-delete, and backoff retries.
  - [x] Zero-downtime swap reindexing command `search:reindex {--swap}` using temporary indexes.
  - [x] Verification command `search:verify {--repair}` for drift detection and automated repair.
  - [x] Diagnostic status command `search:status {--json}` and `ops:check` health integration.
  - [x] Outbox pruning `search:prune` for stale logs and runs.

- [x] **M2 — Query Path: Engine, Fallback, Listing, Suggestions, Logging**
  - [x] `MeilisearchProductSearchEngine` implementing `ProductSearchEngine`.
  - [x] `SearchEngineManager` with circuit breaker and automatic fallback to `DatabaseProductSearchEngine`.
  - [x] Relevance preservation via `ORDER BY FIELD()` with candidate cap.
  - [x] Suggestions integration via `multiSearch` with DB hydration.
  - [x] Privacy filtering via `SearchQueryPrivacyFilter` for `LogSearchTerm` and history.

- [x] **M3 — Relevance: Synonyms, Settings, Golden-Query Evaluation**
  - [x] Starter synonyms dataset `database/seeders/data/search-synonyms.en.json`.
  - [x] Admin Synonyms API (`/api/v1/admin/search/synonyms`) with validation and preview.
  - [x] Realistic fixture dataset seeder (`SearchFixtureSeeder`, $\ge 200$ products).
  - [x] Golden queries dataset `database/seeders/data/search-golden.json` ($\ge 80$ queries).
  - [x] `search:evaluate` command calculating MRR@10, Recall@10, top-1 accuracy, and latency.

- [x] **M4 — Admin: Search Status, Synonyms, Reindex, Analytics**
  - [x] Admin REST endpoints under `/api/v1/admin/search/*` (status, engine kill switch, reindex, verify, runs, analytics, synonyms).
  - [x] Admin frontend page (`/admin/search`) with Status, Synonyms, and Analytics tabs.
  - [x] Unit & component tests with RTL verification.

- [x] **M5 — Deployment Kit, Performance, E2E, CI, Docs, Final Verification**
  - [x] Systemd service unit and docker-compose deployment kit (`deploy/meilisearch/`).
  - [x] Windows dev guide `docs/search/dev-setup.md`.
  - [x] Playwright E2E spec tagged `@cf-search` (`frontend/e2e/16-search-engine.spec.ts`).
  - [x] Critical Flows matrix updated with CF-23 (`docs/testing/critical-flows.md`).
  - [x] Comprehensive documentation suite in `docs/search/` (12 files: README, indexing, relevance-tuning, evaluation, tuning-log, results, dev-setup, deployment, security, privacy, runbook, findings).
  - [x] Security audit passed with 0 vulnerabilities (`php artisan security:audit`).
  - [x] RTL compliance verified with 0 violations (`npm run check:rtl`).
  - [x] All 55 Pest unit and feature tests passing (203 assertions).
  - [x] All 4 frontend vitest component tests passing.