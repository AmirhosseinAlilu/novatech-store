# Phase 15 Testing Dependencies Audit

This document records all package dependencies introduced or audited during Phase 15 (Testing & Quality Hardening).

---

## 1. Dependency Policy Compliance

- **Composer (PHP / Backend)**: **ZERO (0)** new packages added.
  - All test capabilities (Pest, PHPUnit, Mockery, Orchestrator) reuse the existing packages established in Phase 2.
- **npm (Frontend / JavaScript)**: **THREE (3)** new development packages added.
  - All additions are strictly scoped under `devDependencies` in `frontend/package.json`.
  - **Zero production bundle impact**: None of these packages are included or shipped in `dist/assets/`.

---

## 2. Permitted npm DevDependencies Audit

### 2.1 `@playwright/test`
- **Installed Version**: `^1.52.0` (resolved to `1.52.0`)
- **License**: Apache-2.0
- **Category**: `devDependencies`
- **Purpose**:
  - Provides reliable end-to-end testing across modern rendering engines (Chromium, WebKit, Firefox).
  - Handles auto-waiting, network route interception/mocking, responsive viewport emulation (Mobile vs Desktop), and locale/timezone emulation (`en-US`, `UTC`).
- **Production Bundle Impact**: 0 KB (Build output verified with `npm run check:bundle`).
- **Security Audit**: 0 vulnerabilities found via `npm audit`.

### 2.2 `@axe-core/playwright`
- **Installed Version**: `^4.10.1` (resolved to `4.10.2`)
- **License**: MPL-2.0
- **Category**: `devDependencies`
- **Purpose**:
  - Integrates the Deque Axe accessibility engine directly into Playwright specs.
  - Automates WCAG 2.1 Level A and AA audits across critical user journeys (color contrast, aria labels, form controls, dialog focus traps).
- **Production Bundle Impact**: 0 KB.
- **Security Audit**: 0 vulnerabilities found via `npm audit`.

### 2.3 `@vitest/coverage-v8`
- **Installed Version**: `^3.2.7` (matching `vitest` `3.2.7`)
- **License**: MIT
- **Category**: `devDependencies`
- **Purpose**:
  - Enables high-speed native V8 code coverage extraction without requiring Babel or Istanbul instrumentation overhead.
  - Produces LCOV metrics for CI and interactive HTML reports for developer inspection.
- **Production Bundle Impact**: 0 KB.
- **Security Audit**: 0 vulnerabilities found via `npm audit`.

---

## 3. Dependency Verification Command
To verify that no unauthorized production dependencies were added:

```bash
cd frontend
npm ls --prod
```
The output confirms that `@playwright/test`, `@axe-core/playwright`, and `@vitest/coverage-v8` do not appear in the production dependency tree.
