# Operations Runbook: Search Infrastructure

This runbook provides step-by-step diagnostic and incident response procedures for site reliability engineers and operators managing the search infrastructure.

---

## 1. Incident: Meilisearch Down / Connection Timeout

### Symptoms
- `php artisan ops:check` reports `search: CRITICAL: Meilisearch unreachable`.
- Admin search dashboard displays `health: unavailable`.
- Logs contain `Search fallback engaged: Meilisearch unavailable, falling back to database engine`.

### Immediate Actions
1. **Verify Customer Impact**:
   - The storefront automatically falls back to `DatabaseProductSearchEngine`. Customers can still browse and search.
2. **Check Meilisearch Process**:
   ```bash
   systemctl status meilisearch
   journalctl -u meilisearch -n 50 --no-pager
   ```
3. **Restart Meilisearch**:
   ```bash
   systemctl restart meilisearch
   ```
4. **Emergency Kill Switch** (if Meilisearch is in a crash loop):
   In Admin Dashboard (`/admin/search`) toggle the Kill Switch to Disabled, or via CLI:
   ```bash
   php artisan tinker --execute="\App\Models\Setting::updateOrCreate(['key'=>'search.meilisearch_enabled'], ['value'=>false]); \Illuminate\Support\Facades\Cache::forget('setting:search.meilisearch_enabled');"
   ```

---

## 2. Incident: Circuit Breaker Tripped (Circuit Breaker OPEN)

### Symptoms
- Admin Dashboard shows `Circuit Breaker: OPEN`.
- Calls to Meilisearch are temporarily blocked to prevent cascading timeouts.

### Resolution
1. Verify Meilisearch is responding to HTTP queries:
   ```bash
   curl -i http://127.0.0.1:7700/health
   ```
2. Reset Circuit Breaker via Admin Dashboard (`/admin/search` -> Click "Reset") or via CLI:
   ```bash
   php artisan tinker --execute="app(\App\Services\Search\SearchCircuitBreaker::class)->reset();"
   ```

---

## 3. Incident: Outbox Backlog Growing (`search_index_outbox`)

### Symptoms
- `php artisan ops:check` reports `search: WARNING: Outbox backlog exceeds threshold`.
- Product edits in admin take time to appear in search results.

### Resolution
1. Check if the sync worker is running:
   ```bash
   php artisan search:status
   ```
2. Run a manual sync batch with verbose output:
   ```bash
   php artisan search:sync -v
   ```
3. Inspect parked / failing rows:
   ```bash
   php artisan tinker --execute="print_r(\App\Models\Search\SearchIndexOutbox::where('attempts', '>=', 5)->get()->toArray());"
   ```

---

## 4. Routine: Index Drift Verification & Repair

1. Check index synchronization:
   ```bash
   php artisan search:verify
   ```
2. If drift is detected, run automatic repair to enqueue missing/extra documents:
   ```bash
   php artisan search:verify --repair
   ```
3. Flush and sync the repaired documents:
   ```bash
   php artisan search:sync
   ```

---

## 5. Routine: Zero-Downtime Rebuild

To completely rebuild and re-optimize the live index:
```bash
php artisan search:reindex --swap
```
The command streams documents into a temporary index, validates document counts, and performs an atomic index swap without dropping traffic.
