# Search Relevance Evaluation Suite

This document describes the offline evaluation framework, golden queries dataset, and evaluation metrics used to monitor search quality.

## Evaluation Methodology

The evaluation command executes offline queries against both search engines:
```bash
php artisan search:evaluate --engine=both --k=10
```

### Metrics Defined

1. **MRR@K (Mean Reciprocal Rank at K)**:
   Measures how high the first relevant result appears in the returned candidate list:
   $$\text{MRR} = \frac{1}{|Q|} \sum_{i=1}^{|Q|} \frac{1}{\text{rank}_i}$$
   If no relevant item is found within top $K$, reciprocal rank is 0.

2. **Recall@K**:
   Proportion of queries where at least one expected relevant result was retrieved within the top $K$ candidates:
   $$\text{Recall@K} = \frac{1}{|Q|} \sum_{i=1}^{|Q|} \mathbb{I}(\text{hit in top } K)$$

3. **Top-1 Accuracy**:
   Percentage of queries where the top result (rank 1) is a relevant item. Critical for mobile search boxes where only the first item is prominently visible.

4. **Zero-Results Rate**:
   Percentage of queries returning 0 results. Negative test queries (e.g. nonsense strings) are expected to yield 0.

5. **Query Latency (p50 & p95)**:
   Server execution time measured in milliseconds (excluding client network round-trip).

## Golden Queries Breakdown (`database/seeders/data/search-golden.json`)

The suite contains hand-curated English queries across 8 categories:
- **Brand Queries**: Brand names (`samsung`, `apple`, `sony`, `asus`, `lg`).
- **Category Queries**: Broad product category terms (`smartphone`, `laptop`, `power bank`, `smartwatch`).
- **Synonyms Queries**: Colloquial and variant vocabulary (`mobile`, `notebook`, `earbuds`, `watch`, `flash drive`).
- **Model Queries**: Specific consumer models (`Galaxy S24 Ultra`, `iPhone 15 Pro`, `MacBook Air`, `Legion 5`).
- **SKU Queries**: Exact variant codes (`SAM-S24U-512-TI`, `ASUS-G16-I7-4060`).
- **Typo & Stemming Queries**: Common keyboard/spelling errors (`samsng`, `labtop`, `wireles`).
- **Multi-Word Attribute Queries**: Combinations of category, brand, and spec (`asus laptop 16gb`, `samsung galaxy black`).
- **Negative Queries**: Non-existent products verifying clean 0-hit handling without false positive leakage.
