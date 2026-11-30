# Dependency Security Audit (Phase 14)

Automated package dependency audits are performed across backend PHP dependencies via Composer and frontend JavaScript/Node dependencies via npm.

## 1. Backend (`composer audit`)

- **Execution Command**: `composer audit`
- **Result**: `No security vulnerability advisories found.`
- **Status**: ✅ CLEAN (0 vulnerabilities)
- **Policy**: Continuous scanning in CI pipeline. Production dependencies are strictly locked in `composer.lock`.

## 2. Frontend (`npm audit`)

- **Execution Command**: `npm audit`
- **Result**: 4 vulnerabilities identified in development dependencies (`vitest` test runner toolchain):
  - `@vitest/mocker`: Path traversal in redirect mock / code injection via unauthenticated manual mock registration (Moderate).
  - `fast-uri`: URI scheme handling (Moderate, transitive dependency of Vitest).
  - `tinypool`: Prototype pollution gadget in worker options (Critical, sub-dependency of Vitest).

### Risk Assessment & Justification

| Dependency | Scope | Production Impact | Decision & Justification |
|---|---|---|---|
| `vitest` / `@vitest/mocker` / `tinypool` | `devDependencies` (Test runner only) | **ZERO** (Not bundled into frontend production assets) | Running `npm audit fix --force` would bump Vitest across a major breaking version boundary (v3 to v5), causing breaking API changes in unit tests. Because Vitest runs strictly offline during CI/local test suites and is never shipped or exposed in the production bundle (`dist/`), this poses zero runtime security risk to users or production servers. Upgrading will be scheduled in Phase 15 (Testing Suite Overhaul). |
| `fast-uri` | `devDependencies` (Transitive) | **ZERO** (Development test runner dependency only) | Handled alongside test runner modernization in Phase 15. |

Verification of production build bundle via `node scripts/security-scan.mjs` confirmed zero secret leaks, zero eval usage, and zero vulnerable server packages in the compiled static distribution.
