# Search Architecture (Meilisearch + Hybrid Database Fallback)

This document describes the search architecture introduced in Phase 20 for the NovaTech Store e-commerce platform.

## Architecture Overview

```
                      +-----------------------------+
                      |   Storefront Query (?q=...) |
                      +--------------+--------------+
                                     |
                                     v
                       +-------------+-------------+
                       |    SearchEngineManager    |
                       +-------------+-------------+
                                     |
                    +----------------+----------------+
                    |                                 |
                    v (if healthy & enabled)          v (fallback or kill switch)
       +------------+------------+       +------------+------------+
       | MeilisearchProductSearch|       |  DatabaseProductSearch  |
       |         Engine          |       |         Engine          |
       +------------+------------+       +------------+------------+
                    |                                 |
       (Ranked IDs: max 1000)            (Ranked IDs: max 1000)
                    |                                 |
                    +----------------+----------------+
                                     |
                                     v
                       +-------------+-------------+
                       |        ListProducts       |
                       | - Published check (DB)    |
                       | - Prices & Discounts (DB) |
                       | - Inventory Check (DB)    |
                       | - ORDER BY FIELD(ids...)  |
                       +-------------+-------------+
```

## Key Principles & Invariants

1. **Database as Single Source of Truth**:
   Meilisearch only returns ranked product candidate IDs ($N \le 1000$). The database evaluates publication status (`ProductStatus::Active`), inventory availability (`is_in_stock`), prices, discounts, and category subtrees. Stale or poisoned Meilisearch documents can **never** expose draft products, incorrect prices, or out-of-stock items as purchasable.

2. **Zero Network Calls During Customer HTTP Requests**:
   Product creation, price changes, and inventory updates write to `search_index_outbox` in the same database transaction. No synchronous HTTP requests to Meilisearch occur during customer requests. Background workers (`php artisan search:sync`) drain the outbox into Meilisearch.

3. **Circuit Breaker & Automatic Fallback**:
   If Meilisearch fails (5xx, timeouts $>300$ms, or connection down), `SearchEngineManager` immediately delegates to `DatabaseProductSearchEngine` without interrupting customer navigation. 5 consecutive failures trip the circuit breaker for 30 seconds.

4. **Unicode Text Normalization**:
   All terms undergo `TextNormalizer` folding (Unicode digit folding, confusable script normalization, zero-width whitespace normalization, lowercase) before reaching Meilisearch or the database.

5. **Customer Privacy Protection**:
   Personal data ($\ge 8$ consecutive digits, emails, card numbers, IBANs) is stripped from search query persistent logs by `SearchQueryPrivacyFilter`.
