# Architecture decision records

| ID | Title |
|----|--------|
| [ADR-001](ADR-001-project-structure.md) | One repo: `backend/` + `frontend/` |
| [ADR-002](ADR-002-modular-monolith.md) | Modular monolith, not microservices |
| [ADR-003](ADR-003-frontend-state-management.md) | TanStack Query vs Zustand |
| [ADR-004](ADR-004-product-variant-model.md) | Variant is the SKU |
| [ADR-005](ADR-005-money-in-cents.md) | Integer USD cents (`*_cents`); formatted in UI only |
| [ADR-006](ADR-006-authentication.md) | Sanctum SPA cookies |
| [ADR-007](ADR-007-api-versioning.md) | `/api/v1` envelope |
| [ADR-008](ADR-008-node-version.md) | Node 22 LTS |
| [ADR-009](ADR-009-admin-architecture.md) | Admin in the same React SPA |
| [ADR-010](ADR-010-role-model.md) | One `role` column, not full RBAC |
| [ADR-011](ADR-011-catalog-attribute-model.md) | One attribute dictionary with a `type`, normalised assignments |
