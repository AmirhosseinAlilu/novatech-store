# ADR-002 — Modular monolith

- Status: Accepted
- Date: 2026-10-08

## Context

The product must grow toward a large catalog and checkout while remaining maintainable by a small team.

## Decision

Use a modular monolith: one Laravel app, one MySQL database, one React SPA. Organize by features/actions, not by microservices.

Explicitly out of scope unless a later problem requires them: Kubernetes, GraphQL, CQRS, event sourcing, Kafka, RabbitMQ, extra repository layers.

## Consequences

Transactions (orders, inventory) stay in one database. Operational cost stays low. If a module becomes too large, we extract folders (`app/Domains/`) before extracting services.
