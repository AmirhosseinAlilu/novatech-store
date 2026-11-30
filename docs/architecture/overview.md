# Architecture overview

NovaTech Store is a **modular monolith** in a single repository.

```text
Browser (React SPA, LTR)
        │  HTTPS / local Laragon
        │  cookie session (Sanctum)
        ▼
Laravel 12  →  /api/v1  →  MySQL 8
        │
        └── queues/jobs (Laravel, later; no extra broker)
```

## Why this shape

A small team can own one deployable API and one SPA. Catalog, cart, checkout, and admin share one database and one permission model. Splitting into microservices, GraphQL, or extra message brokers would add cost without a current scale requirement.

## Applications

| App | Role |
|-----|------|
| `backend/` | Source of truth: auth, catalog, price, stock, orders, payments, admin APIs |
| `frontend/` | Presentation: React 19 storefront + `/admin` |

There is no second admin frontend and no Livewire/Blade storefront.

## Request flow (backend)

```text
HTTP → Route → Middleware → Form Request → Controller → Action/Service → Eloquent → DB
                                                                      → API Resource → JSON
```

Controllers stay thin. Writes that change money or stock go through Actions inside a transaction when needed.

## State split (frontend)

- **TanStack Query:** products, cart, orders, account — anything from the API
- **Zustand:** menus, modals, guest cart token, UI prefs — not a second product cache

## Non-goals (until a real need)

Microservices, Kubernetes, GraphQL, CQRS, event sourcing, Kafka, RabbitMQ, a generic repository layer, a separate admin SPA.

## Related documents

- [Backend](backend.md)
- [Frontend](frontend.md)
- [Database](database.md)
- [Testing](testing.md)
- [API](../api/overview.md)
- [ADRs](../decisions/)
