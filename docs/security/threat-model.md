# Security Threat Model (Phase 14)

This document formalizes the threat model for the NovaTech Store e-commerce platform, defining protected assets, threat actors, security trust boundaries, top abuse cases, and mitigating architectural controls.

## 1. Protected Assets

| Asset | Sensitivity | Impact of Compromise |
|---|---|---|
| **Customer PII** (Full names, mobile phones, national IDs, postal addresses) | Confidential | Legal/regulatory exposure, loss of trust |
| **Authentication Credentials** (Passwords, Sanctum bearer tokens, session cookies) | High | Account takeover, unauthorized purchases |
| **Payment & Financial Transactions** (Payment references, order amounts, bank gateway callbacks) | Critical | Financial fraud, double spending, unauthorized fulfillment |
| **Pricing & Inventory Integrity** (Product variant stock, USD cents pricing, coupon discounts) | High | Arbitrary price manipulation, stock exhaustion races |
| **Administrative & Moderation Powers** (Catalog changes, user roles, refunds, audit logs) | High | Platform compromise, defacement, unrecorded tampering |

## 2. Threat Actors & Motivations

1. **Anonymous Crawlers & Scrapers**: Extracting product pricing, competitor data, or exploiting unthrottled endpoints to cause denial of service.
2. **Malicious Customers**: Attempting IDOR (accessing other users' orders/addresses), coupon reuse, inventory manipulation, race conditions, or stored XSS in reviews/questions.
3. **Account Takeover Attackers**: Credential stuffing, brute-forcing login endpoints, or session fixation attacks.
4. **Disgruntled/Compromised Staff**: Unauthorized administrative mutations, role escalations, or unlogged actions.
5. **Payment Gateway Intermediaries / MITM**: Intercepting or spoofing gateway verification callbacks.

## 3. Trust Boundaries

```
[ Browser / Client ] (Untrusted)
        │
   HTTPS / TLS (1.3)
   CORS Allowed Origins Whitelist
   CSP Enforce / Report-Only
        ▼
[ Reverse Proxy / Nginx / SPA Shell ] (Perimeter)
        │
   SecurityHeaders (nosniff, X-Frame-Options: DENY, Permissions-Policy)
   Central Rate Limiters (IP & User buckets)
   RequestId Generation & Tracing
        ▼
[ Laravel API Core (Kernel) ] (Trusted Application)
        │
   Authentication (Sanctum stateful cookies / Bearer tokens)
   Route Guarding (Explicit public allowlist vs auth:sanctum)
   Role & Permission Middleware (active + permission:*)
   User-Scoped Model Lookups (Strict IDOR prevention)
   FormRequest Strict Validation & Whitelisting
        ▼
[ Database & Storage ] (Trusted Data Layer)
   MySQL (Strict Mode, Bound Parameters only, Zero unescaped string interpolation)
   Storage (Strict MIME validation, random server filenames, no executable scripts)
```

## 4. Top Abuse Cases & Mitigating Controls

| Abuse Scenario | Architectural Mitigating Control | Evidence / Test |
|---|---|---|
| **Inventory Race / Double Sell** | Pessimistic database locking (`lockForUpdate`) inside database transactions during checkout and order placement. | `ConcurrencyTest.php` |
| **IDOR (Insecure Direct Object Reference)** | All owner-scoped entities (orders, addresses, cart, notifications, reviews) are queried exclusively through the authenticated `$request->user()` relation or explicit `where('user_id', $user->id)`. Returns 404 rather than 403 to prevent entity existence enumeration. | `IdorSweepTest.php` |
| **Credential Stuffing & Timing Attacks** | Central rate limiter on login (`10 requests / min / IP`), progressive lockouts, and dummy bcrypt verification when email does not exist to equalize execution time. | `AuthHardeningTest.php` |
| **Stored XSS in User Content** | All user submissions (reviews, questions, comments) pass through `UserTextSanitizer` / `TextNormalizer` to strip HTML/scripts prior to DB storage. Rendered via structured text components without raw HTML. | `XssStorageTest.php` |
| **Payment Verification Spoofing** | Payment outcome is decided exclusively via server-side verification with bank gateway servers; callbacks cannot self-declare payment success. Supported HMAC signature verification. | `PaymentTest.php` |
| **Sensitive Data Exposure in Logs** | `LogRedactor` Monolog processor strips passwords, tokens, cookies, secrets, CVV, and card data across all logging channels. Dedicated daily `security` log channel. | `OpsAndLoggingTest.php` |
| **Malicious File Uploads (Web Shells)** | Image uploads pass through `ImageProcessor`, rejecting SVG, re-encoding images via GD, stripping EXIF/GPS, generating random hexadecimal filenames, and storing in non-executable paths. | `UploadSecurityTest.php` |
| **Administrative Bypass** | Every administrative route enforces `auth:sanctum`, `active` account verification, and specific Spatie permission middleware. Every admin mutation triggers an immutable `AuditLog` entry. | `RouteGuardTest.php` |
