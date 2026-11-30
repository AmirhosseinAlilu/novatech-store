# Phase 15 Quality Findings & Defect Log

| Finding ID | Severity | Component | Description | Root Cause | Remediation | Commit |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **BUG-15-01** | High | Mockery / Logging | `BadMethodCallException` on `Log::withContext()` | Phase 14 added structured log context calls not declared in test base mock | Added `withContext` and `withoutContext` to default mocked methods on `TestCase` | `46fe35f` |
| **BUG-15-02** | Medium | Catalog API | `AdminAttributeCrudTest` status code mismatch | Phase 5 introduced index route returning 200 rather than 405 | Aligned test expectation with existing catalog endpoint behavior | `46fe35f` |
| **BUG-15-03** | Medium | Route Guards | Route drift in `AdminAuthorizationTest` and `HealthEndpointTest` | New routes (`/csp-report`, blog comments) added in Phase 13/14 not accounted for | Updated route whitelist and documented exclusions | `46fe35f` |
| **BUG-15-04** | Low | Auth Validation | `RegistrationTest` password rules | Phase 14 hardened passwords to require numeric digits | Updated invalid password test dataset to expect digit requirement | `46fe35f` |
| **BUG-15-05** | High | Database / E2E | Attribute column missing in `E2ESeeder` | Used `is_variant` column name instead of `type` | Changed column to `'type' => 'variant'` in `E2ESeeder.php` | `ca185d9` |
| **BUG-15-06** | Medium | Config Cache | Direct `env()` call outside config | Added `env('RATE_LIMIT_MULTIPLIER')` directly in `AppServiceProvider` | Moved setting to `config/shop.php` and referenced `config()` | `a35b057` |
| **BUG-15-07** | Medium | Test Isolation | Duplicate province key violation in `OrderPricingServiceTest` | Hardcoded `Province::create` slug without idempotency | Changed to `Province::firstOrCreate` for idempotent province fixture lookup | `a35b057` |
| **BUG-15-08** | Low | Test Assertion | False positive failure in `ReviewNotificationsTest` | Substring match `not->toContain((string)$review->id)` matched `#059669` CSS color | Targeted assertion to `/reviews/` link path rather than loose integer | `a35b057` |
| **BUG-15-09** | Low | Static Analysis | Unused variables in `arch.test.ts` and `contracts.check.ts` | Variables declared for static typing not exported or consumed | Exported contract types/samples and removed dead variables | `ca185d9` |
