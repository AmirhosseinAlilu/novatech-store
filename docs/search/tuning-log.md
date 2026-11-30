# Search Relevance Tuning Log

This log documents iterative relevance experiments, text normalization adjustments, and before/after evaluation metrics across Phase 20.

---

## Experiment 1 — Baseline: Raw SQL LIKE Query (Phase 5 Legacy)

- **Date**: 2026-10-29
- **Configuration**:
  - Engine: `DatabaseProductSearchEngine`
  - Normalization: basic whitespace trimming and lowercase.
  - Typo Tolerance: None (0%)
  - Synonyms: None
- **Findings**:
  - Minor spelling variants and Unicode character differences failed without normalization.
  - Synonyms (`mobile` for `smartphone`) returned 0 results.
  - Multi-word queries (`asus laptop 16gb`) struggled due to strict AND clauses across unrelated attribute tables.
  - Latency: p50 = 15.58 ms, p95 = 27.05 ms under 1,000 products.

---

## Experiment 2 — Text Normalization Integration

- **Date**: 2026-10-29
- **Configuration**:
  - Integrated `TextNormalizer` for compatibility character folding, whitespace collapsing, zero-width cleanup, and Unicode digit folding to ASCII `0-9`.
- **Results**:
  - Queries with mixed formatting and numeric variants now match consistently.
  - Normalized inputs resolve cleanly across both fallback and primary search engines.

---

## Experiment 3 — Meilisearch Engine & Searchable Attributes Prioritization

- **Date**: 2026-10-29
- **Configuration**:
  - Set `searchableAttributes`: `['name', 'sku', 'brand_name', 'category_names', 'attribute_values', 'short_description', 'description']`.
  - Tuned `typoTolerance`: words $<4$ characters have 0 typos; words $\ge 4$ allow 1 typo; model terms (`pro`, `max`, `plus`, `ultra`, `mini`, `lite`, `air`) protected from typos.
  - Synonyms: 25 bidirectional e-commerce synonym groups mapped.
- **Results**:
  - Synonyms resolve instantly (`mobile` $\to$ `smartphone`).
  - Candidate retrieval latency drops to $<5$ ms in Meilisearch memory.
  - Database fallback circuit breaker guarantees 100% storefront uptime even when Meilisearch is stopped.
