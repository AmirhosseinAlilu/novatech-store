# ADR-006 — Authentication

- Status: Accepted
- Date: 2026-10-08

## Context

The UI is a first-party SPA on Laragon/production domains. Tokens in `localStorage` are exposed to XSS.

## Decision

Use **Laravel Sanctum SPA cookie** authentication for the web app (`withCredentials`, CSRF). Do not store access tokens in `localStorage`.

Roles to introduce in Phase 3: `customer`, `admin`, `support`. Full permission matrix can grow later. Frontend route protection is UX; Policies are mandatory for resources.

## Consequences

`SANCTUM_STATEFUL_DOMAINS` and CORS must list the Vite origin and the Laragon host. Mobile clients, if added later, may use tokens without changing cookie auth for the web SPA.
