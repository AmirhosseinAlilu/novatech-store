# ADR-003 — Frontend state management

- Status: Accepted
- Date: 2026-10-08

## Context

E-commerce UIs mix remote data (catalog, cart) with ephemeral UI (menus, modals). Duplicating API data in a global store causes stale prices and stock.

## Decision

- **TanStack Query** for server state (anything loaded from `/api/v1`).
- **Zustand** for client state (UI, guest cart token only).
- **React Hook Form + Zod** for form state and input validation.

Do not cache product or order entities in Zustand.

## Consequences

Cache invalidation follows Query keys after mutations. Guest token in Zustand (or an httpOnly cookie later) is not a second cart database; the cart itself remains on the server.
