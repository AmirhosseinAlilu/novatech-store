# Phase 12 — Admin panel progress

Branch: `feat/phase-12-admin` (baseline commit `15fc57c` imports phases 0–11).

## Skills availability (verified at session start)

| Skill | Status |
|-------|--------|
| `laravel-tdd` | FOUND |
| `db-optimizer` | FOUND |
| `rest-api-expert` | FOUND |
| `ui-ux-pro-max` | FOUND |
| `emil-kowalski-ui` | FOUND |
| `git-workflow` | FOUND (loaded) |
| `task-observer` | FOUND (loaded) |

## Audit note (M0 prerequisite)

- **Roles/permissions**: `users.role` ∈ customer/admin/support (Phase 3, ADR-010). `permissions` + `permission_user` exist since Phase 11 with `reviews.moderate`, `questions.moderate|answer` only. `User::hasPermission()` bypasses for `role=admin`. `permission:` middleware = any-of. **Gap**: spec wants Manager / Product Manager / Order Manager / Content Manager as distinct roles — `users.role` only has 3 values. Decision: keep `role` (customer/admin/support), implement the five spec roles as **permission bundles** (named presets in `AdminPermissionsSeeder` + `roles` config), since adding role values without per-endpoint granularity gains nothing the permission table already provides. `GET /admin/roles` returns these bundles with `assignable` computed per actor.
- **`active` user flag**: `users.is_active` does NOT exist. Needed for `active` middleware + M5 deactivate. → new migration in M0.
- **`AuditLogger`**: exists (`record(action, entityType, entityId, userId, metadata)`), `ip_hash` = sha256(ip + app key). **Gap**: spec wants HMAC and a diff helper. → extend in M0 (`recordDiff()` with field allow-list; switch `ip_hash` to `hash_hmac('sha256', ip, app key)`).
- **Discounts**: `discounts`/`discount_items` tables do NOT exist (only `max_discount_percent` aggregate). → new in M3.
- **Banners/pages/settings/navigation**: none exist. → new in M7.
- **Shipments**: exist (Phase 10). `order_notes` does not. → new in M4.
- **Image pipeline**: `ReviewImageProcessor` (review profile only). → generalize to shared `ImageProcessor` with `review`/`product`/`banner` profiles in M2/M7.
- **Invoice seller config**: `config/shop.php` `seller.*`; M7 settings must fall back to it.
- **Existing admin surface**: Phase 4 catalog writes under `auth:sanctum` + `role:admin`; Phase 11 moderation under `permission:`. Route-guard test must treat `role:admin` as satisfying the admin-gate rule (it is strictly stricter than any permission).
- **Frontend**: Phase 6+ foundation present (router, http, ui kit, RequireAuth/RequireRole, AdminLayout stub with 4 ComingSoon routes, paths.admin*).
- **Test framework**: Pest (694 green at baseline).
- **`check:rtl`**: script exists, passes at baseline.

## Milestones

- [x] Baseline + audit (this file, commit 15fc57c)
- [x] M0 — Admin foundation — backend + frontend complete; all M0 tests green; commit pending
- [ ] M1 — Dashboard
- [ ] M2 — Catalog & inventory
- [ ] M3 — Discounts & coupons
- [ ] M4 — Orders/payments/shipments/refunds
- [ ] M5 — Users & roles
- [ ] M6 — Moderation UI & audit log
- [ ] M7 — Content, settings & storefront wiring
- [ ] M8 — Hardening, performance, docs
