# Frontend

React + TypeScript + Vite SPA for Shop (storefront and admin).

This directory is a **placeholder** in Phase 1. Scaffolding happens after backend foundation (Phase 6, or earlier if Phase 2 explicitly includes a Vite app). Do not implement catalog, cart, checkout, or admin CRUD here in Phase 1.

## Intended stack

- React + TypeScript + Vite
- Tailwind CSS (RTL, Persian-first)
- React Router
- TanStack Query (server state)
- Zustand (client UI state only)
- Axios (one shared client)
- React Hook Form + Zod
- ESLint + Prettier

## Intended layout

```text
src/
├── app/              # providers, router, error boundary
├── features/
│   ├── auth/
│   ├── catalog/
│   ├── cart/
│   ├── wishlist/
│   ├── compare/
│   ├── checkout/
│   ├── orders/
│   ├── account/
│   └── admin/
├── shared/
│   ├── ui/
│   ├── api/          # Axios instance
│   ├── hooks/
│   ├── lib/
│   ├── types/
│   └── utils/
├── layouts/
└── styles/
```

Node version for this project: **22 LTS** (`.nvmrc` at repo root).

See `docs/architecture/frontend.md`.
