# API Contract Fixtures & Verification Architecture

## Overview

The API contract boundary between the Laravel backend and React frontend is formally codified through 27 canonical JSON fixtures stored under `docs/api/fixtures/`.

Every contract guarantees:
1. **Unified Response Envelope**: Every endpoint returns `{ success: true, data: T, meta: {...}, errors: [] }` or `{ success: false, data: null, meta: {...}, errors: [{ code, message, field }] }`.
2. **Error Code Schemas**: Unified error envelopes for `401_unauthenticated`, `403_forbidden`, `404_not_found`, `422_validation_error`, and `429_too_many_requests`.
3. **Integer Currency Values**: All monetary amounts are represented as integer USD cents. Float/decimal amounts are strictly forbidden.

## Automated Verification

- **Backend**: `backend/tests/Feature/Contracts/ContractTest.php` validates live controller responses against fixture schemas and validates that changing keys fails the test.
- **Frontend**:
  - `frontend/src/contracts/contracts.test.ts`: Runtime Vitest verification against fixture payloads.
  - `frontend/src/contracts/contracts.check.ts`: TypeScript static assertion tests enforcing compile-time type safety.
