# Local Development Setup Guide (Windows & Linux)

This guide walks through setting up Meilisearch for local development on Windows (Laragon / Standalone binary / Docker) and Linux.

## Option A: Windows Binary (Fastest, No Docker Needed)

1. **Download Meilisearch Binary**:
   Download `meilisearch-windows-amd64.exe` from [Meilisearch GitHub Releases](https://github.com/meilisearch/meilisearch/releases/tag/v1.12.0).
2. **Place in Laragon Bin Directory**:
   Save as `C:\laragon\bin\meilisearch\meilisearch.exe`.
3. **Start Meilisearch**:
   Open a terminal and run:
   ```powershell
   & "C:\laragon\bin\meilisearch\meilisearch.exe" --db-path="C:\laragon\data\meili_data" --master-key="dev-master-key-change-in-prod-12345" --http-addr="127.0.0.1:7700"
   ```
4. Verify by visiting `http://127.0.0.1:7700/health` in your browser:
   ```json
   {"status":"available"}
   ```

## Option B: Docker Desktop / Podman

```bash
docker run -d -p 7700:7700 \
  -e MEILI_MASTER_KEY="dev-master-key-change-in-prod-12345" \
  -v meili_dev_data:/meili_data \
  getmeili/meilisearch:v1.12
```

## Configuring the Application

1. **Generate Scoped API Keys**:
   Run the provisioning command using the master key:
   ```bash
   php artisan search:provision --master-key="dev-master-key-change-in-prod-12345"
   ```
   The command outputs two keys:
   - `Search Key` (Read-only, safe for frontend / query path)
   - `Admin Key` (Index settings and document push)

2. **Update `backend/.env`**:
   Add the scoped keys (NEVER the master key):
   ```env
   SEARCH_ENGINE=meilisearch
   MEILI_HOST=http://127.0.0.1:7700
   MEILI_SEARCH_KEY="<PROVISIONED_SEARCH_KEY>"
   MEILI_ADMIN_KEY="<PROVISIONED_ADMIN_KEY>"
   MEILI_INDEX_PREFIX=shop
   ```

3. **Populate Synonyms & Fixture Catalog**:
   ```bash
   php artisan db:seed --class=SearchSynonymsSeeder
   php artisan db:seed --class=SearchFixtureSeeder
   ```

4. **Run Initial Reindex**:
   ```bash
   php artisan search:reindex --swap
   ```

5. **Start Outbox Worker**:
   ```bash
   php artisan search:sync
   ```
