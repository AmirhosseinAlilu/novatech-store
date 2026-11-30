# Indexing Pipeline & Outbox Architecture

This document details the outbox-driven asynchronous indexing pipeline, zero-downtime swap reindexing, and index drift verification.

## 1. Outbox Table (`search_index_outbox`)

```sql
CREATE TABLE search_index_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity VARCHAR(32) NOT NULL, -- product, category, brand, settings
    entity_id BIGINT UNSIGNED NULL,
    op VARCHAR(16) NOT NULL,     -- upsert, delete, settings
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    available_at TIMESTAMP NULL,
    locked_until TIMESTAMP NULL,
    last_error TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY search_outbox_entity_op_unique (entity, entity_id, op),
    INDEX search_outbox_claim_index (available_at, locked_until)
);
```

### Coalescing Writes
The unique key `(entity, entity_id, op)` guarantees that multiple edits to the same product within a sync cycle collapse into a single pending outbox row.

## 2. Sync Worker (`php artisan search:sync`)

1. **Leased Claims**: Worker claims up to 100 available rows using atomic `UPDATE ... SET locked_until = now() + 60s WHERE locked_until IS NULL OR locked_until < now()`.
2. **Chunked Hydration**: Hydrates full product models with brands, categories, variants, and attribute values in a single eager-loaded query.
3. **Batch Transport**: Sends up to 500 documents per HTTP POST request to `/indexes/{index}/documents`.
4. **Compare-and-Delete**: Successfully indexed rows are deleted by primary key.
5. **Exponential Backoff**: On failure, attempts count increments and `available_at` backs off ($2^{attempts} \times 5$ seconds). After 5 failed attempts, rows are parked and alerted.

## 3. Zero-Downtime Swap Reindex (`php artisan search:reindex --swap`)

To rebuild the search index without downtime or serving empty results during indexing:
1. Provisions temporary index: `{prefix}_{env}_{name}_tmp_{timestamp}`.
2. Applies current schema settings (searchable attributes, ranking rules, synonyms).
3. Streams published products in chunks of 500 into the temporary index.
4. Verifies document count: checks `count(db) === count(meili)`. If count mismatch exceeds 1%, the operation aborts and the temporary index is deleted, leaving the live index untouched.
5. Atomic Swap: calls `/indexes/swap-indexes` to swap the temporary index with the live index instantaneously.
6. Cleans up old temporary index.

## 4. Drift Verification (`php artisan search:verify --repair`)

- Compares database published product IDs against Meilisearch index IDs.
- Calculates drift percentage: `(missing + extra) / total_db`.
- If drift $> 1\%$, sends an operational alert.
- When `--repair` is specified, automatically enqueues missing products as `upsert` and extra IDs as `delete` in the outbox.
