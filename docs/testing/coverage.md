# Code Coverage Architecture & Setup Guide

This document details how code coverage is configured, measured, and enforced across the backend and frontend codebases.

---

## 1. Frontend Coverage (Vitest + `@vitest/coverage-v8`)

The frontend uses Vitest's native V8 coverage provider for ultra-fast, source-map accurate branch, line, and function coverage.

### Running Coverage

From the `frontend/` directory (or repo root via `npm --prefix frontend run test:coverage`):

```bash
cd frontend
npm run test:coverage
```

### Coverage Reports & Inspection
- **Terminal Summary**: Printed directly to stdout upon test completion.
- **LCOV Format**: Generated at `frontend/coverage/lcov.info` (consumed by CI pipelines and code coverage badges).
- **Interactive HTML Report**: Generated at `frontend/coverage/index.html`.

To view the interactive HTML report in your browser on Windows:
```powershell
Start-Process frontend/coverage/index.html
```

### Coverage Scoping & Exclusions
Configured in `frontend/vite.config.ts`:
- **Included**: All source files under `frontend/src/**/*.{ts,tsx}`.
- **Excluded**:
  - Type declaration files (`**/*.d.ts`).
  - Contract fixture type checkers (`contracts.check.ts`).
  - Test files (`**/*.test.{ts,tsx}`, `**/*.spec.{ts,tsx}`).
  - Test setup and mocks (`src/test/**`, `src/mocks/**`).
  - Playwright E2E tests (`e2e/**`).

---

## 2. Backend Coverage (Laravel + Pest + PCOV / Xdebug)

Backend coverage measurement requires a PHP coverage driver enabled in the PHP runtime (`pcov` or `xdebug`).

### Enabling PCOV in Laragon (Recommended)

PCOV is significantly faster than Xdebug for testing:
1. Download `php_pcov.dll` compatible with PHP 8.2 (x64 Thread Safe or Non-Thread Safe matching Laragon's build).
2. Place `php_pcov.dll` in `F:\laragon\bin\php\PHP_8.2.8_Windows.x64\ext\`.
3. Open `F:\laragon\bin\php\PHP_8.2.8_Windows.x64\php.ini` and add:
   ```ini
   extension=pcov
   pcov.enabled=1
   pcov.directory=app
   ```
4. Restart Apache/PHP or open a fresh PowerShell terminal.

### Alternative: Enabling Xdebug
In `php.ini`:
```ini
zend_extension=xdebug
xdebug.mode=coverage
```

### Running Backend Coverage

Once the driver is active:

```powershell
cd backend

# Text summary with minimum threshold check
php artisan test --coverage --min=80

# Generate full HTML report
php artisan test --coverage-html coverage-report
```

To view the generated report on Windows:
```powershell
Start-Process backend/coverage-report/index.html
```

### Critical Backend Path Coverage Priorities
Backend test coverage prioritizes financial and inventory business invariants:
- `App\Services\Allocator` (100% path coverage)
- `App\Services\OrderPricingService` (100% path coverage)
- `App\Services\CouponService` (100% path coverage)
- `App\Services\InventoryService` (100% path coverage)
- `App\Actions\TransitionOrderStatusAction` (100% state coverage)
- `App\Actions\HandleGatewayCallbackAction` (100% payment transition coverage)

---

## 3. Continuous Integration Enforcement

In GitHub Actions (`.github/workflows/ci.yml`):
- Frontend coverage runs on every push and pull request via `npm run test:coverage`.
- The `frontend/coverage/` artifact is automatically archived and retained for 7 days.
- Pull requests failing strict coverage thresholds or failing test runs are blocked from merging.
