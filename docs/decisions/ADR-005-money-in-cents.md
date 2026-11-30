# ADR-005 — Money in integer USD cents

- Status: Accepted
- Date: 2026-10-08

## Context

Mixing currency units or floating-point decimals in SQL causes rounding and off-by-10 errors.

## Decision

Store and calculate **integer USD cents (`*_cents`)** only. The API returns integer cents; formatted currency display (`$...`) is a presentation option in the UI. The backend never stores or computes decimal floats for money.

## Consequences

No floats for money. Formatters live in the SPA. Tests assert integer cents. Payment gateways that expect a different unit are converted only inside the gateway adapter.
