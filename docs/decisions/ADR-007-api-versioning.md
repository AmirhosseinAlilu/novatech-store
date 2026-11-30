# ADR-007 — API versioning and response contract

- Status: Accepted
- Date: 2026-10-08

## Context

The SPA and API will evolve independently. Mixed JSON shapes slow the frontend.

## Decision

- Prefix: `/api/v1`
- Envelope: `{ success, data, meta, errors }` for success and failure
- Breaking changes require `/api/v2`

HTTP status codes remain meaningful (401, 403, 404, 409, 422, 429, 500).

## Consequences

A shared exception renderer in Laravel must wrap all API errors. Resources output `data`; pagination goes in `meta`.
