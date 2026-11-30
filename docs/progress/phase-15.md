# Phase 15 — Testing & Quality Hardening Progress

**Branch**: `feat/phase-15-testing`  
**Started**: 2026-10-27  
**Status**: COMPLETED (All milestones M0-M7 complete and verified)

---

## Skills Evidence Table

| Skill | Verified Status | Location / Point of Use | Evidence / Purpose |
| :--- | :--- | :--- | :--- |
| `laravel-tdd` | FOUND | `tests/Feature/`, `tests/Unit/`, `tests/Arch/` | Pest conventions, TDD red-green bug fixes, datasets, RefreshDatabase |
| `db-optimizer` | FOUND | M0 baseline, M4 E2E seeder, slow test profiling | Query count budgets, index integrity, test execution profiling |
| `rest-api-expert` | FOUND | M2 contract fixtures (`docs/api/fixtures/`) | API response envelope validation, contract tests, error code schemas |
| `ui-ux-pro-max` | FOUND | M4/M5 Playwright E2E & Axe accessibility | RTL compliance, aria-labels, semantic form roles, focus management |
| `emil-kowalski-ui` | FOUND | Frontend tests & E2E assertions | Reduced-motion handling, micro-interactions, dialog/toast transitions |
| `git-workflow` | FOUND | Throughout all milestones | Atomic conventional commits, branch management, clean working tree |
| `task-observer` | FOUND | Milestone start & finish | Progress tracking, canonical milestone checklist, blocker reporting |

---

## Milestone Checklist

- [x] **M0 — Test Audit, Guardrails, and Baselines**
  - [x] PHPUnit / Pest guardrails in `backend/phpunit.xml` (`failOnRisky`, `failOnWarning`, `beStrictAboutTestsThatDoNotTestAnything`, `beStrictAboutOutputDuringTests`, `cacheResult="false"`).
  - [x] Dedicated test database regex guard in `tests/TestCase.php` (`/(_test|_testing|_e2e)$/`).
  - [x] Frontend Vitest guardrails in `frontend/src/test/setup.ts` (trap unhandled `console.error` and `console.warn`) and `frontend/vite.config.ts`.
  - [x] Audit tools implemented: `backend/app/Console/Commands/TestsAuditCommand.php` and `scripts/tests-audit.mjs`.
  - [x] Critical flows matrix generator implemented: `scripts/flow-matrix.mjs` -> `docs/testing/critical-flows.md`.
  - [x] Resolved baseline failures:
    - Lazy loading on `ProductVariant` and `Address` in `DatabaseSeeder`.
    - Lazy loading on `Product.primaryImage` in `ListOwnReviewsController`.
    - Duplicate region slug collision resolved via idempotent seeding in `IdorSweepTest` and `MassAssignmentTest`.
    - `PaymentTest`: handled `Log::withContext()` mock interception on critical mismatch and refund tests.
    - `AdminAttributeCrudTest`: updated index assertion for admin catalog dictionary.
    - `AdminAuthorizationTest` & `HealthEndpointTest`: accounted for Phase 13/14 routes (`csp-report`, blog comments).
    - `RegistrationTest`: aligned password rule assertions with Phase 14 security rules.
  - [x] Backend suite (842+ tests) and Frontend suite (111 tests) 100% green.

- [x] **M1 — Backend Invariants, Replays, Boundaries & Architecture**
  - [x] Invariant tests for Allocator (CF-06), Inventory ledger (CF-10) in `InventoryLedgerInvariantTest.php`.
  - [x] State machine transition matrix tests for `OrderStatus` (CF-09) in `OrderStateMachineInvariantTest.php`.
  - [x] Idempotency replay tests for critical mutations (orders, payment callbacks) in `IdempotencyReplayTest.php`.
  - [x] Boundary and time travel tests (order expiry window, coupon validity windows) in `TimeBoundaryTest.php`.
  - [x] Arch tests in `tests/Feature/Arch/ArchTest.php` (layered architecture rules, strict controller conventions).

- [x] **M2 — API Contract Fixtures**
  - [x] Generate standard JSON contract fixtures under `docs/api/fixtures/` (27 core endpoints and error envelopes).
  - [x] Backend contract test `tests/Feature/Contracts/ContractTest.php` asserting responses against contract fixtures.
  - [x] Frontend contract compatibility verification `frontend/src/contracts/contracts.check.ts` and `frontend/src/contracts/contracts.test.ts`.

- [x] **M3 — Frontend Coverage & Guardrails**
  - [x] Installed `@vitest/coverage-v8` in `frontend/`.
  - [x] Configured v8 coverage reporting in `frontend/vite.config.ts`.
  - [x] Coverage enforcement and frontend architectural assertions (`frontend/src/arch.test.ts`).
  - [x] Added store unit/integration tests (`guestCartStore.test.ts`, `compareStore.test.ts`). Total frontend tests: 127 across 23 files, 100% pass.

- [x] **M4 & M5 — Playwright E2E Infrastructure & Critical Journeys**
  - [x] Installed `@playwright/test` and `@axe-core/playwright`.
  - [x] Configured `playwright.config.ts` (cross-browser, mobile viewports, `en-US` locale, `UTC` timezone).
  - [x] E2E database management: `.env.e2e.example`, `php artisan e2e:reset` with strict safety refusals, `E2ESeeder` reading from `seed-data.json`.
  - [x] Image fixture generator `e2e/scripts/make-fixtures.php` and deterministic seed dataset in `e2e/fixtures/seed-data.json`.
  - [x] Verified infra with `tests/Feature/E2E/E2EInfraTest.php` (4 passed, 28 assertions).
  - [x] Built `dist-e2e` for preview web server.
  - [x] Implemented 12 Critical User Journeys (01 to 12) covering `@cf-01` through `@cf-16` with automated axe-core accessibility checks.
  - [x] Documented architecture, ports, and Windows specifics in `docs/testing/e2e.md`.

- [x] **M6 — Mutation Spot-Checks & Flake Hunt**
  - [x] Targeted mutation testing runner `scripts/mutation-spotcheck.mjs` verifying 26 mutations on critical business logic classes (`Allocator`, `OrderPricingService`, `CouponService`, `InventoryService`, `TransitionOrderStatusAction`, `EnsureUserHasRole`, `EnsureUserHasPermission`, `ReviewEligibilityService`, `HandleGatewayCallbackAction`, `PlaceOrderAction`, `CartPricingService`, `E2EResetCommand`).
  - [x] Generated `docs/testing/mutation.md` documenting 24/26 (92%) killed mutants.
  - [x] Verified zero surviving mutations in git working tree.
  - [x] Stress & flake hunt:
    - 3× frontend shuffled runs (`vitest run --sequence.shuffle`) with 100% pass across 127 tests.
    - Full randomized backend suite (`artisan test --order-by=random`).
    - Resolved 3 edge cases discovered during randomized testing (`config('shop.rate_limit_multiplier')`, province unique key idempotency, email HTML id substring collision). All tests 100% green.

- [x] **M7 — CI Pipeline & Final Documentation**
  - [x] GitHub Actions workflow `.github/workflows/ci.yml` (multi-job matrix for backend, frontend coverage/audit, and Playwright E2E).
  - [x] Scheduled stress workflow `.github/workflows/nightly.yml` (concurrency races & mutation testing).
  - [x] Universal verification script `scripts/verify.mjs` (timing summary, `--ci` and `--e2e` support; 12/12 gates PASS).
  - [x] Complete testing documentation suite:
    - `docs/testing/strategy.md` (pyramid, naming conventions, invariants, exclusion guidelines).
    - `docs/testing/findings.md` (all 9 defects identified & resolved during Phase 15).
    - `docs/testing/results.md` (1,067 tests across 133 files, 100% green, 92.3% mutation score).
    - `docs/testing/contracts.md` (27 JSON contract fixtures & automated verification).
    - `docs/testing/coverage.md` (Vitest v8 coverage & Laragon PCOV/Xdebug setup).
    - `docs/testing/ci.md` (workflow architecture, secrets policy, portability guide).
    - `docs/testing/dependencies.md` (zero Composer additions, 3 audited devDependencies).
    - `docs/architecture/testing.md` (testing architecture in monolith).
  - [x] Updated `README.md` with full testing commands and execution guides.
