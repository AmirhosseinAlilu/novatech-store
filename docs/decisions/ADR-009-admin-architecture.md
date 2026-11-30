# ADR-009 — Admin architecture

- Status: Accepted
- Date: 2026-10-08

## Context

Staff need product, order, inventory, and user tools. A second app (Filament, Livewire, or another SPA) would duplicate auth and design.

## Decision

One React application. Admin routes under `/admin`. Admin APIs under `/api/v1/admin`. Authorization is enforced in Laravel (roles/permissions). Sibling Laragon project `store` (Livewire) is **not** the admin for Shop.

## Consequences

Shared UI kit and Axios client. Bundle splitting can isolate admin chunks later. No Filament/Livewire admin unless this decision is explicitly reversed.
