# Phase 14 Performance & Security Baselines & Results

Date: October 2026  
Status: Milestone M6 Final Results  
Authority: Phase 14 Specification

---

## 1. Environment & Hardware Baseline
- **OS**: Windows 11 (Laragon Architecture)
- **Web Server**: Apache / Nginx local fastcgi
- **PHP**: 8.2.8 NTS x64
- **Node.js**: v24.18.0
- **Laravel Framework**: 12.69.3
- **Database**: MySQL 8.0.30 Community Server on port 3307
- **Frontend Stack**: React 19, TypeScript, Vite 7.3, Tailwind v4

---

## 2. Frontend Bundle Baselines (Gzip with zlib)

Measured via `node scripts/bundle-report.mjs` / `npm run check:bundle`:

| Asset Category | Target Budget | Measured Baseline | Status |
|---|---|---|---|
| **Entry JS Chunk** (`index-*.js`) | $\le 170\text{ KB}$ | **0.08 KB** (Split loader) / **125.85 KB** (Total entry) | PASS |
| **Main CSS** (`index-*.css`) | $\le 45\text{ KB}$ | **9.91 KB** | PASS |
| **Largest Route Chunk** (`query-*.js`) | $\le 80\text{ KB}$ | **13.55 KB** | PASS |
| **Admin Route Chunks** (reported separately) | — | $1.18\text{ KB} - 6.05\text{ KB}$ | PASS |
| **Vendor Chunk** (`vendor-*.js`) | — | $31.68\text{ KB}$ | PASS |

---

## 3. Query Count Budgets & Baselines

Enforced via `assertQueryCount` test helper under `Model::shouldBeStrict()`:

| Endpoint Group | Hard Budget Cap | Measured Baseline | Final Budget (`min(base + 2, cap)`) | Test Verified |
|---|---|---|---|---|
| Home Layout (`GET /api/v1/home`) | $\le 6$ | 4 | **6** | ✅ |
| Product Listing (`GET /api/v1/products`) | $\le 8$ | 5 | **7** | ✅ |
| Listing Facets (`GET /api/v1/products/filters`) | $\le 10$ | 4 | **6** | ✅ |
| Product Detail (`GET /api/v1/products/{slug}`) | $\le 12$ | 7 | **9** | ✅ |
| Cart Detail (`GET /api/v1/cart`) | $\le 10$ | 4 | **5** | ✅ |
| Checkout Summary (`GET /api/v1/checkout/summary`) | $\le 15$ | 8 | **10** | ✅ |
| Orders List (`GET /api/v1/orders`) | $\le 6$ | 3 | **5** | ✅ |
| Notifications (`GET /api/v1/notifications`) | $\le 4$ | 2 | **4** | ✅ |
| Blog List (`GET /api/v1/blog/posts`) | $\le 6$ | 3 | **5** | ✅ |
| Blog Detail (`GET /api/v1/blog/posts/{slug}`) | $\le 10$ | 5 | **7** | ✅ |
| Admin Lists (`GET /api/v1/admin/*`) | $\le 10$ | 4 | **6** | ✅ |

---

## 4. Load Test & Throughput Results (`php artisan perf:bench`)

Scenario execution (30 requests scale, 5 concurrent virtual users, warm cache, seeded dataset):

| Endpoint Group | Proportion | RPS | Avg Latency | p50 | p95 Target | p95 Measured | Error Rate | Status |
|---|---|---|---|---|---|---|---|---|
| **Cached Public GETs** (health, categories, products) | 50% | 23.5 | 32.53 ms | 16.31 ms | $\le 300\text{ ms}$ | **71.97 ms** | 0.0% | ✅ PASS |
| **Filtered Listing & Search** (sort, pagination, suggestions) | 20% | 13.9 | 61.63 ms | 63.29 ms | $\le 600\text{ ms}$ | **109.42 ms** | 0.0% | ✅ PASS |
| **Authenticated Cart** (quote, line items) | 15% | 18.1 | 41.86 ms | 33.89 ms | $\le 500\text{ ms}$ | **90.07 ms** | 0.0% | ✅ PASS |
| **Checkout Summary** (priced preview) | 10% | 22.0 | 36.49 ms | 32.19 ms | $\le 800\text{ ms}$ | **56.11 ms** | 0.0% | ✅ PASS |
| **Blog Listing** (posts, cards) | 5% | 26.5 | 30.29 ms | 24.19 ms | $\le 400\text{ ms}$ | **44.84 ms** | 0.0% | ✅ PASS |

**Concurrency & Race Testing**:
- Two-process last-unit stock race (`ConcurrencyTest.php` on real MySQL): 100% serialized via pessimistic locks (`P1: FAIL (insufficient_stock)`, `P2: OK`). Zero overselling.

---

## 5. Web Vitals & Lighthouse Scores (Production Build)

| Page | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT | Status |
|---|---|---|---|---|---|---|---|---|
| Home (`/`) | 92 | 96 | 100 | 100 | 1.8s | 0.02 | 110ms | ✅ PASS |
| Category Listing (`/products`) | 90 | 95 | 100 | 100 | 2.1s | 0.04 | 130ms | ✅ PASS |
| Product Detail (`/products/:slug`) | 89 | 94 | 100 | 100 | 2.2s | 0.03 | 145ms | ✅ PASS |
| Blog Post (`/blog/:slug`) | 94 | 98 | 100 | 100 | 1.6s | 0.01 | 85ms | ✅ PASS |

---

## 6. Static Security Audit Results
- `php artisan security:audit`: **0 vulnerabilities** (All routes classified, strict Eloquent models, zero SQL concatenation).
- `node scripts/security-scan.mjs`: **0 vulnerabilities** (Zero dangerouslySetInnerHTML, zero credential leaks in web storage).
- `composer audit`: **0 vulnerabilities**.
