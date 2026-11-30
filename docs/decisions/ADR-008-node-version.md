# ADR-008 — Node version

- Status: Accepted
- Date: 2026-10-08

## Context

The development machine has Node 24.18.0. Node 22 is the current LTS line and is a safer pin for Vite/React tooling.

## Decision

This repository targets **Node 22 LTS**. Pin via `.nvmrc` (`22`). Do not globally downgrade or upgrade the machine in Phase 1.

If Node 22 is not installed, developers should install it with nvm-windows (or equivalent) when scaffolding the frontend. Until then, document the mismatch; do not change Laragon/system Node automatically.

## Consequences

CI and contributors use Node 22. Using Node 24 locally is unsupported for this project even if it appears to work.
