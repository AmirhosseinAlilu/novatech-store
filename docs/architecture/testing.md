# Testing & Quality Architecture

This document describes the testing architecture, quality guardrails, and verification methodologies across the modular monolith.

---

## 1. Quality Architecture Overview

The system employs a four-tier testing pyramid to guarantee business invariant enforcement, zero database corruption, and high regression resistance:

```text
               ▲
              / \
             /E2E\             12 Playwright specs (Desktop & Mobile, WCAG 2.1 AA Axe)
            /=====\
           /Contract\          27 Canonical API JSON Fixtures (Pest ↔ Vitest)
          /===========\
         / Integration \       Feature Tests, Order State Transitions, DB Invariants
        /===============\
       /      Unit       \     Domain Allocator, Pricing Resolvers, State Stores
      /═══════════════════\
```

---

## 2. Testing Layers & Isolation Standards

| Layer | Environment | Runner | Database Policy | Target Execution Time |
| :--- | :--- | :--- | :--- | :--- |
| **Unit** | Isolated memory | Pest / Vitest | No database access | < 50ms per test |
| **Feature / Integration** | Laravel / MySQL | Pest | Dedicated `shop_testing` schema with `RefreshDatabase` | < 250ms per test |
| **Contract** | Schema Fixtures | Pest / Vitest | Validates against static JSON contract fixtures | < 10ms per test |
| **E2E Journeys** | Full browser + Vite preview | Playwright | Dedicated `shop_e2e` schema reset via `e2e:reset` | 2–5s per journey |

---

## 3. Strict Quality Guardrails

1. **Database Safety Regex**:
   - `tests/TestCase.php` and `E2EResetCommand.php` enforce a strict regular expression match: `/(shop_testing|shop_e2e|_testing|_e2e)$/`.
   - Any attempt to run tests or destructive seeders against `shop` (local dev) or production throws an immediate hard fatal exception.
2. **Zero Unhandled Output / Warnings**:
   - Configured in `backend/phpunit.xml`: `failOnRisky="true"`, `failOnWarning="true"`, `beStrictAboutOutputDuringTests="true"`.
   - Vitest hook in `frontend/src/test/setup.ts`: any uncaught `console.error` or `console.warn` fails the test.
3. **No Arbitrary Sleep Waits**:
   - Tests must never call `sleep()`, `usleep()`, or Playwright `page.waitForTimeout()`.
   - Asynchronous assertions must rely on explicit polling (`expect.poll()`, web-first locators).
4. **Zero Production Leaks in CI**:
   - CI runs on isolated container services using dummy keys; no production secrets or external API access.

---

## 4. Critical Flow Traceability

Every critical commerce and security capability is assigned an immutable flow identifier (`@cf-01` to `@cf-16`) mapped in `docs/testing/critical-flows.md`.

- Every business invariant, feature test, and Playwright spec carries its corresponding `@cf-xx` tag.
- Matrix generator `scripts/flow-matrix.mjs` verifies test coverage across all 16 critical flows.

---

## 5. Mutation & Invariant Verification

- **Invariant Test Suite**:
  - `InventoryLedgerInvariantTest`: Total inventory conservation (`on_hand = available + reserved`).
  - `OrderStateMachineInvariantTest`: Complete finite state machine transition legality.
  - `IdempotencyReplayTest`: Deterministic replay protection for order placement and payment callbacks.
  - `TimeBoundaryTest`: Graceful boundary handling for order expiry and promotional coupon windows.
- **Targeted Mutation Testing**:
  - Automated by `scripts/mutation-spotcheck.mjs`.
  - Evaluates 26 synthetic mutations across 12 mission-critical business classes.
  - Minimum killed mutant threshold: ≥ 80% (Achieved: 92.3%).

---

## 6. Related Documents

- [Testing Strategy & Standards](../testing/strategy.md)
- [API Contract Verification](../testing/contracts.md)
- [Critical Flows Traceability](../testing/critical-flows.md)
- [Playwright E2E Setup & Journeys](../testing/e2e.md)
- [Mutation Testing Log](../testing/mutation.md)
- [Test Coverage Guide](../testing/coverage.md)
- [CI Pipeline Documentation](../testing/ci.md)
- [Phase 15 Defect Log](../testing/findings.md)
