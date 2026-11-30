# ADR-001 — Project structure

- Status: Accepted
- Date: 2026-10-08

## Context

NovaTech Store is greenfield. We need one place for Laravel and React without splitting the backend and frontend across separate repositories.

## Decision

One Git repository containing:

- `backend/` — Laravel 12 API
- `frontend/` — React + Vite SPA
- `docs/` — architecture, API contract, ADRs

No nested Git repos. Single repository root for clean CI and release packaging.

## Consequences

Clone once, branch once. CI later can build both apps. Phase 2 creates the Laravel project inside `backend/`. Phase 6 creates the Vite app inside `frontend/`.
