# Meilisearch Deployment Kit

This folder contains the production and staging deployment definitions for Meilisearch in the NovaTech Store platform.

## Contents

- `docker-compose.yml`: Containerized setup pinning `getmeili/meilisearch:v1.12` with memory bounds (2GB limit), healthchecks, and internal loopback binding (`127.0.0.1:7700`).
- `meilisearch.service`: Hardened systemd service file for bare-metal Linux deployments with security sandboxing and file descriptor limits (`LimitNOFILE=65535`).
- `env.example`: Safe template for Meilisearch environment variables.

## Key Security Protocols

1. **Loopback Binding**: Meilisearch must strictly listen on `127.0.0.1:7700` or an internal VPC overlay. It must never be exposed directly to the public internet without an API gateway or reverse proxy.
2. **Master Key Isolation**: The `MEILI_MASTER_KEY` resides **only** on the Meilisearch server (`/etc/meilisearch.env` or Docker env). It is **strictly prohibited** in the web application's `.env`.
3. **Scoped Keys**: The application uses scoped API keys:
   - Search Key: Read-only access to `/indexes/*/search` and `/multi-search`.
   - Admin Key: Restricted to `/indexes/*/documents` and `/indexes/*/settings`.
4. **Provisioning**: Generate scoped keys using:
   ```bash
   php artisan search:provision --master-key="YOUR_MASTER_KEY"
   ```
