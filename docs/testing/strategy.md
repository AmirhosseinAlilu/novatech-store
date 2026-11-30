# Testing Strategy & Quality Standards

## 1. Testing Pyramid Architecture

```
         ▲
        / \
       /E2E\        12 Critical User Journeys (Playwright + Axe Accessibility)
      /=====\
     /Contract\     27 JSON Contract Fixtures (Backend Pest ↔ Frontend Vitest)
    /===========\
   / Integration \  Feature Tests, State Machine Invariants, Replay Guards, DB
  /===============\
 /      Unit       \ Unit Tests, Value Objects, Pricing Resolver, Allocator, Normalizers
/═══════════════════\
```

### Layer Responsibilities
- **Unit (Pest / Vitest)**: Fast (< 50ms), pure calculations, algorithms (`Allocator`), text normalizers, backed enum methods, store state transitions. No database hits.
- **Integration / Feature (Pest / RefreshDatabase)**: HTTP endpoints, authentication, database transactions, order state transitions, idempotency replays, stock hold expiration.
- **Contract Verification**: 27 canonical JSON schema fixtures under `docs/api/fixtures/`. Validated on backend via `ContractTest.php` and on frontend via `contracts.test.ts` and `contracts.check.ts`.
- **E2E (Playwright)**: Full browser interactions across Desktop Chrome and Mobile Chrome viewports. Automated axe-core accessibility checks on all critical routes.

---

## 2. Naming Conventions & Tagging

- **Backend Tests**: `it('does something', ...)` or `test('...')`.
- **Flow Tagging**: Every test covering a critical business capability carries `@cf-xx` matching `docs/testing/critical-flows.md`.
- **Test Grouping**:
  - `concurrency`: Heavy multi-process race tests run against MySQL.
  - `arch`: Architecture rule assertions.
  - `contracts`: Schema validation tests.

---

## 3. Test Invariants & Strict Guardrails

- **Zero Unhandled Output**: `beStrictAboutOutputDuringTests="true"` and `beStrictAboutTestsThatDoNotTestAnything="true"` in `phpunit.xml`.
- **Zero Raw Sleeps**: Tests must never use `sleep()` or `waitForTimeout()`; web-first assertions and polling (`expect.poll()`) only.
- **Dedicated Testing Database**: Enforced regex guard `/_testing$/` or `/_e2e$/` in `tests/TestCase.php` and `E2EResetCommand.php`.
- **Zero Development Database Pollution**: Production/local database `shop` is protected by hard exceptions if targeted by test suites.

---

## 4. What NOT to Test

- Third-party library internals (e.g. testing whether Eloquent saves or React renders).
- Framework plumbing without custom logic.
- Trivial getters/setters without domain behavior.
