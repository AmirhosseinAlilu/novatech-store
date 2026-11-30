# ADR-010 — Role model

- Status: Accepted
- Date: 2026-10-14

## Context

Phase 3 needs to know who is a customer, who is staff, and who is neither. Three things pulled in different directions:

- `docs/architecture/database.md` listed `roles`, `permissions`, and their pivots as the Phase 3 deliverable — "Spatie or equivalent".
- `docs/decisions/ADR-006-authentication.md` and `ADR-009-admin-architecture.md` name three roles and defer a full permission matrix.
- The Phase 3 brief rules out building a full RBAC or permissions-management system, and rules out public role-management endpoints.

No endpoint in Phase 3 asks "may this support agent refund an order they did not handle?" — there is no order yet. The only question anything actually asks today is "is this user an admin?".

## Decision

One `role` column on `users`:

- `string(20)`, default `customer`, indexed, added by `2026_10_13_000000_add_role_to_users_table`.
- Backed by `App\Enums\UserRole` (`customer`, `admin`, `support`), cast on the model.
- **One role per user.** A pivot table would allow none or many, and "no role" has no meaning here.
- A string column, never a native MySQL `ENUM` — adding a case later is a code change without a migration.
- `User::hasRole(...)` is the only place a role decides anything; reach it through the `role` middleware alias or a Policy.
- `role` is not in `User::$fillable` and appears in no Form Request. Registration assigns `customer` server-side. No endpoint, public or private, changes a role in Phase 3.

No `roles`, `permissions`, or pivot tables, and no package was added.

## Consequences

- `docs/architecture/database.md` was corrected: its roles/permissions/pivots line described the original sketch, not what Phase 3 was asked to build.
- Admin authorization today is coarse: "holds `admin`" or "holds `admin` or `support`". That is enough for the first admin endpoints and not enough for a graduated permission matrix.
- Revisit when an endpoint needs finer granularity than a role — most likely with the admin phase, where per-area permissions (products vs orders vs users) start to matter. The migration path is additive: keep `role` as the coarse gate, add permissions alongside it.
- If multiple roles per user are ever genuinely needed, that is a new ADR and a pivot table; nothing here is load-bearing against it.

## Notes

Two conflicts with the Phase 3 brief were reported and resolved in favour of earlier decisions:

1. **Roles schema** — the brief forbids a full RBAC system; `docs/architecture/database.md` had promised one. The brief won, and the database doc was corrected.
2. **Timezone** — storage uses UTC across all database tables, with display timezone configurable via `APP_DISPLAY_TIMEZONE`. The earlier Phase 1 UTC storage decision won, per the standing "Phase 1 decision is the source of truth" rule.
