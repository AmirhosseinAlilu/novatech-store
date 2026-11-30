# Security Findings & Remediation Log (Phase 14)

All security findings identified during sweeps, static analysis, or automated testing are recorded here with severity, reproduction test, and remediation details.

| ID | Finding | Severity | Component / Path | Remediation / Fix | Verifying Test |
|---|---|---|---|---|---|
| SEC-001 | Account enumeration via login timing difference | Medium | `app/Actions/Auth/LoginUser.php` | Evaluated dummy bcrypt hash for nonexistent users to equalize execution time | `tests/Feature/Security/AuthHardeningTest.php` |
| SEC-002 | Session fixation risk during credential authentication | High | `app/Actions/Auth/LoginUser.php` | Explicitly invoked `session()->regenerate()` upon successful authentication | `tests/Feature/Security/AuthHardeningTest.php` |
| SEC-003 | Default session cookie insecure outside HTTPS production | Medium | `config/session.php` | Defaulted `secure` cookie flag to `true` whenever `APP_ENV === 'production'` | `config/session.php` |
| SEC-004 | Missing tracking ID and Retry-After exposure in CORS headers | Low | `config/cors.php` | Exposed `Retry-After` and `X-Request-Id`; allowed `X-Request-Id` | `tests/Feature/Security/CorsTest.php` |
| SEC-005 | Missing CSP and standard security response headers | Medium | Global HTTP Stack | Created `SecurityHeaders` middleware injecting nosniff, frame denial, and CSP headers | `tests/Feature/Security/HeadersTest.php` |
| SEC-006 | Unrestricted response caching on authenticated endpoints | Medium | Private Route Groups | Created `NoStoreForPrivate` middleware enforcing `no-store, private` on authenticated requests | `tests/Feature/Security/HeadersTest.php` |
| SEC-007 | `AuditLog` mass assignment exception under Eloquent strict mode | Medium | `app/Models/AuditLog.php` | Added `created_at` to `$fillable` on `AuditLog` | `tests/Feature/Security/MassAssignmentTest.php` |
| SEC-008 | `BrandResource` missing attribute exception under Eloquent strict mode | Low | `app/Http/Resources/BrandResource.php` | Applied `$this->whenHas(...)` guards for partial column selections | `tests/Feature/Performance/QueryBudgetTest.php` |
| SEC-009 | `ProductDetailResource` and `SeoMetaResolver` strict mode exception on omitted columns | Low | `app/Models/Product.php` | Added accessors for `sku`, `meta_title`, and `meta_description` returning null safely | `tests/Feature/Performance/QueryBudgetTest.php` |
| SEC-010 | DatabaseSeeder strict mode lazy loading on ProductVariant relations | Low | `database/seeders/DatabaseSeeder.php` | Eager loaded `product` on variants and `province, city` on addresses | `php artisan migrate:fresh --seed` |

### Severity Summary
- **High**: 1 finding (SEC-002) - Resolved
- **Medium**: 5 findings (SEC-001, SEC-003, SEC-005, SEC-006, SEC-007) - Resolved
- **Low**: 4 findings (SEC-004, SEC-008, SEC-009, SEC-010) - Resolved
- **Critical**: 0 findings
