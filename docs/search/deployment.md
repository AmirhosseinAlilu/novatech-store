# Production Deployment Guide

This guide describes deploying Meilisearch into production for the NovaTech Store platform.

## Architecture & Topology

- **Dedicated Host or Co-located Container**: Run Meilisearch on an internal network loopback (`127.0.0.1:7700`) or within an internal Docker VPC.
- **Firewall Rule**: Port 7700 must **never** be exposed to public networks. Only the Laravel backend application connects to port 7700.
- **Resource Sizing**:
  - RAM: 2 GB minimum, 4 GB recommended for up to 100,000 products.
  - Disk: Fast NVMe SSD storage (`/var/lib/meilisearch/data.ms`).
  - CPU: 2 vCPUs minimum.

## Bare-Metal Linux Deployment (Systemd)

1. **Install Binary**:
   ```bash
   curl -L https://github.com/meilisearch/meilisearch/releases/download/v1.12.0/meilisearch-linux-amd64 -o /usr/local/bin/meilisearch
   chmod +x /usr/local/bin/meilisearch
   ```

2. **Create Service User and Directories**:
   ```bash
   useradd -r -s /bin/false meilisearch
   mkdir -p /var/lib/meilisearch
   chown -R meilisearch:meilisearch /var/lib/meilisearch
   ```

3. **Deploy Configuration & Service**:
   - Copy `deploy/meilisearch/env.example` to `/etc/meilisearch.env` (permissions `0600`).
   - Copy `deploy/meilisearch/meilisearch.service` to `/etc/systemd/system/meilisearch.service`.
   - Start and enable:
     ```bash
     systemctl daemon-reload
     systemctl enable --now meilisearch
     ```

## Scheduled Tasks (Crontab / Scheduler)

Add the following commands to Laravel's scheduler in `routes/console.php` or crontab:
- `search:sync`: runs every minute to process outbox documents.
- `search:verify`: runs every 6 hours to detect document drift.
- `search:prune`: runs daily to clean up expired runs and parked records.

```php
Schedule::command('search:sync')->everyMinute()->withoutOverlapping();
Schedule::command('search:verify --repair')->everySixHours()->withoutOverlapping();
Schedule::command('search:prune')->daily();
```
