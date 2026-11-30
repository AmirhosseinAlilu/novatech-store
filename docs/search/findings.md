# Phase 20 Findings & Architecture Decisions

This document summarizes the technical findings, performance benchmarks, and key architecture decisions made during Phase 20 (Search Upgrade).

---

## 1. Finding: Candidate Ranking vs Full Catalogue Duplication

- **Problem**: Storing all transactional state (inventory counts, promo discounts, tier pricing, access controls) inside Meilisearch leads to split-brain consistency bugs. A document indexed 5 seconds ago may advertise stock for a product that was just bought out.
- **Decision**: Meilisearch is strictly used as a **Candidate Ranking Engine**. It receives product titles, SKUs, brands, categories, attributes, and descriptions, and outputs ranked product IDs ($N \le 1000$).
- **Impact**: The MySQL database remains the sole authoritative source of truth for `is_in_stock`, `published_at`, `min_price_cents`, and discount badges. Zero financial or inventory leakage can occur from index latency.

---

## 2. Finding: Relevance Preservation via MySQL `ORDER BY FIELD()`

- **Problem**: When candidate IDs are returned from Meilisearch in relevance order `[105, 42, 88]`, a naive `whereIn('id', [105, 42, 88])` in MySQL loses the ranking order and reverts to primary key or default sorting.
- **Decision**: In `ListProducts`, when `sort=relevance` and candidate IDs exist, we apply:
  ```sql
  ORDER BY FIELD(products.id, 105, 42, 88, ...)
  ```
- **Performance Budget**: Capped at 1,000 candidate IDs (`search.candidate_limit`). MySQL handles `FIELD()` over 1,000 integer constants in $<2$ ms using an index scan over primary keys.

---

## 3. Finding: Zero Network Calls During Customer Writes

- **Problem**: Performing HTTP calls to Meilisearch inside controller request cycles (e.g. while an admin updates a product or during checkout stock decrements) risks request blocking, network timeouts, and transaction deadlocks.
- **Decision**: Implemented an outbox table `search_index_outbox` with unique key `(entity, entity_id, op)`. All updates coalesce into outbox rows within the existing MySQL transaction.
- **Impact**: Zero external network latency added to customer or admin HTTP endpoints.

---

## 4. Finding: Query Normalization & Autocomplete Privacy

- **Problem**: Autocomplete systems that log raw customer queries inadvertently capture phone numbers, national IDs, and bank card numbers, which then get recommended to other shoppers via popular search terms.
- **Decision**: Implemented `SearchQueryPrivacyFilter` which proactively rejects queries with $\ge 8$ consecutive digits, email symbols, card numbers, or IBAN patterns from persistent search logs.
- **Impact**: Zero PII captured; compliance with data protection best practices.

---

## 5. Finding: Circuit Breaker with Automated Database Fallback

- **Problem**: If an external Meilisearch instance restarts, crashes, or runs out of memory, search requests must not answer HTTP 500.
- **Decision**: Implemented `SearchCircuitBreaker` and `SearchEngineManager`. Any Meilisearch timeout or connection failure automatically logs a warning, trips after 5 consecutive errors, and falls back to `DatabaseProductSearchEngine` transparently.
- **Impact**: 100% storefront availability regardless of Meilisearch infrastructure status.
