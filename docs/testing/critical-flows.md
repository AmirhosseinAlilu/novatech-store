# Critical Flows Traceability Matrix (Phase 15)

This document tracks coverage across the Critical Flows of the NovaTech Store platform across Backend (Pest/PHPUnit), Frontend Unit/Integration (Vitest), and End-to-End (Playwright) suites.

| Flow ID | Flow Title | Invariants & Requirements | Backend Tests | Frontend Tests | E2E Tests | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **CF-01** | **Authentication & Session Management**<br>_Registration, login, logout, password reset, Sanctum stateful session cookies, CSRF protection, and account profile._ | Session tokens cannot be forged; passwords hashed with bcrypt rounds >= 12 (prod) / 4 (test); guest cart preserved on login. | 12 test files | 0 test files | 3 test files | ⚠️ Expanding |
| **CF-02** | **Public Catalog & Search**<br>_Category hierarchy, brand filtering, attribute filtering, product search, suggestion autocomplete, popular queries, and search history._ | Draft/unpublished products never visible to public; filter counts reflect active query; search history respects privacy deletion. | 16 test files | 1 test files | 3 test files | ✅ Covered |
| **CF-03** | **Cart Operations & Merging**<br>_Cart items add/update/remove, guest cart merging upon login, inventory sanitizer, and price quote calculation._ | Quantity cannot exceed available stock; price recalculation uses current prices; guest cart merges idempotently on login. | 5 test files | 1 test files | 2 test files | ✅ Covered |
| **CF-04** | **Wishlist & Product Comparison**<br>_Wishlist toggling, move-to-cart action, and multi-product attribute matrix comparison._ | Wishlist items unique per user; compare matrix highlights differences; out-of-stock items displayed with correct status. | 2 test files | 1 test files | 2 test files | ✅ Covered |
| **CF-05** | **Checkout: Addresses & Shipping**<br>_Province/city selector, delivery address CRUD, postal code validation, and shipping method fee calculation._ | Postal code format validated; city belongs to chosen province; shipping fee strictly computed from selected method. | 1 test files | 0 test files | 2 test files | ⚠️ Expanding |
| **CF-06** | **Checkout: Allocation & Stock Hold**<br>_Atomic stock hold reservation, hold duration expiration, and automated background stock release on payment timeout._ | No double-booking / overselling under concurrency; hold expires after configured window (e.g. 15-30m); release is idempotent. | 3 test files | 0 test files | 2 test files | ⚠️ Expanding |
| **CF-07** | **Checkout: Coupons & Discounts**<br>_Coupon validation, fixed vs percentage calculation, order minimum threshold, per-user usage limits, and expiration._ | Discount cannot exceed order total; expired/maxed coupons rejected; coupon usage marked consumed only upon successful payment. | 3 test files | 0 test files | 2 test files | ⚠️ Expanding |
| **CF-08** | **Checkout: Payment Gateway & Callback**<br>_Payment initiation, gateway redirection, callback verification, amount matching, and idempotent transaction recording._ | Amount mismatch immediately fails payment and triggers security alert; duplicate callback is safe no-op; late success triggers re-reserve or refund flag. | 5 test files | 1 test files | 2 test files | ✅ Covered |
| **CF-09** | **Order Lifecycle & State Transitions**<br>_Order state machine: AwaitingPayment -> Paid -> Processing -> Shipped -> Delivered / Cancelled / Refunded, with full audit trail._ | State transitions follow strict DAG (directed acyclic graph); invalid transitions rejected; all status mutations audit-logged. | 11 test files | 2 test files | 1 test files | ✅ Covered |
| **CF-10** | **Inventory Ledger & Stock Integrity**<br>_Ledger-based stock adjustments: reserve, commit, release, and admin manual stock adjustments with reason tracking._ | Reserved + Available = Total Stock; physical stock cannot drop below zero; every delta logged with causality. | 4 test files | 0 test files | 1 test files | ⚠️ Expanding |
| **CF-11** | **Customer Feedback & Moderation**<br>_Product reviews, star ratings, question & answer threads, admin moderation queue (approve/reject/edit)._ | Unapproved reviews/questions hidden from public; approved reviews update product aggregate rating; admin actions audit-logged. | 11 test files | 0 test files | 1 test files | ⚠️ Expanding |
| **CF-12** | **Blog, CMS & SEO Infrastructure**<br>_Blog post creation with structured content blocks, comments, XML sitemaps, robots.txt, 301 URL redirects, and JSON-LD schema._ | Draft posts inaccessible to guests; 301 redirects preserve query parameters; structured data valid Schema.org format. | 8 test files | 6 test files | 2 test files | ✅ Covered |
| **CF-17** | **Outbound Webhooks: Outbox, Signing & Delivery**<br>_Webhook event mapping with data minimization, Stripe-style HMAC-SHA256 signing, concurrency lease-locking outbox dispatch, backoff retries, and SSRF defense._ | Events minimized without PII; timestamps within 300s tolerance; dual-secret rotation supported; endpoints protected by SSRF URL guard; delivery failures back off and auto-disable after threshold. | 18 test files | 1 test files | 1 test files | ✅ Covered |
| **CF-18** | **Agent Tool API & Human-Approved Drafts**<br>_Scoped API client authentication, rate-limited agent catalog and orders lookup with timing equalization, untrusted text wrapper, and drafts human-in-the-loop review workflow._ | Global kill switch disables all agent and webhook operations; agent mutations prohibited on money/inventory/orders/coupons/roles; all agent proposals require admin review via drafts queue. | 17 test files | 2 test files | 1 test files | ✅ Covered |
| **CF-23** | **Search Upgrade: Meilisearch & Hybrid Fallback**<br>_Meilisearch primary search engine with database fallback, Unicode normalization & synonyms, outbox-driven async indexing, zero-downtime swap reindex, circuit breaker, query privacy filtering, golden-query evaluation suite, and admin search tools._ | Database remains 100% authoritative for publication status, price, stock, discounts; zero network calls during HTTP requests; automatic graceful fallback on Meilisearch timeout/5xx; sensitive PII (phones, national IDs, card numbers, IBANs) excluded from search logs. | 6 test files | 1 test files | 1 test files | ✅ Covered |

## Detailed Test File Mappings

### CF-01 — Authentication & Session Management
- **Description**: Registration, login, logout, password reset, Sanctum stateful session cookies, CSRF protection, and account profile.
- **Key Invariants**: Session tokens cannot be forged; passwords hashed with bcrypt rounds >= 12 (prod) / 4 (test); guest cart preserved on login.

**Backend Coverage (12 files):**
  - `backend/tests/Feature/Admin/Catalog/AdminAuthorizationTest.php`
  - `backend/tests/Feature/Auth/LoginTest.php`
  - `backend/tests/Feature/Auth/LogoutTest.php`
  - `backend/tests/Feature/Auth/OtpAuthenticationTest.php`
  - `backend/tests/Feature/Auth/PasswordChangeTest.php`
  - `backend/tests/Feature/Auth/PasswordResetTest.php`
  - `backend/tests/Feature/Auth/ProfileTest.php`
  - `backend/tests/Feature/Auth/RegistrationTest.php`
  - _...and 4 more files_

**Frontend Coverage (0 files):**
  - _None tagged yet_

**E2E Coverage (3 files):**
  - `frontend/e2e/02-cart-persistence-merge.spec.ts`
  - `frontend/e2e/03-auth-lifecycle.spec.ts`
  - `frontend/e2e/10-auth-ux-gates.spec.ts`

---

### CF-02 — Public Catalog & Search
- **Description**: Category hierarchy, brand filtering, attribute filtering, product search, suggestion autocomplete, popular queries, and search history.
- **Key Invariants**: Draft/unpublished products never visible to public; filter counts reflect active query; search history respects privacy deletion.

**Backend Coverage (16 files):**
  - `backend/tests/Feature/Admin/Catalog/AdminAttributeCrudTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminAuthorizationTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminBrandCrudTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminCategoryCrudTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminListAndInventoryTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminProductCrudTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminProductImageTest.php`
  - `backend/tests/Feature/Admin/Catalog/AdminProductVariantTest.php`
  - _...and 8 more files_

**Frontend Coverage (1 files):**
  - `frontend/src/features/orders/useOrderFilters.test.tsx`

**E2E Coverage (3 files):**
  - `frontend/e2e/01-guest-browse.spec.ts`
  - `frontend/e2e/10-auth-ux-gates.spec.ts`
  - `frontend/e2e/12-resilience-a11y-smoke.spec.ts`

---

### CF-03 — Cart Operations & Merging
- **Description**: Cart items add/update/remove, guest cart merging upon login, inventory sanitizer, and price quote calculation.
- **Key Invariants**: Quantity cannot exceed available stock; price recalculation uses current prices; guest cart merges idempotently on login.

**Backend Coverage (5 files):**
  - `backend/tests/Feature/Cart/CartTest.php`
  - `backend/tests/Feature/Cart/CompareTest.php`
  - `backend/tests/Feature/Cart/WishlistTest.php`
  - `backend/tests/Feature/Invariants/IdempotencyReplayTest.php`
  - `backend/tests/Feature/Messaging/AbandonedCartTest.php`

**Frontend Coverage (1 files):**
  - `frontend/src/stores/guestCartStore.test.ts`

**E2E Coverage (2 files):**
  - `frontend/e2e/01-guest-browse.spec.ts`
  - `frontend/e2e/02-cart-persistence-merge.spec.ts`

---

### CF-04 — Wishlist & Product Comparison
- **Description**: Wishlist toggling, move-to-cart action, and multi-product attribute matrix comparison.
- **Key Invariants**: Wishlist items unique per user; compare matrix highlights differences; out-of-stock items displayed with correct status.

**Backend Coverage (2 files):**
  - `backend/tests/Feature/Cart/CompareTest.php`
  - `backend/tests/Feature/Cart/WishlistTest.php`

**Frontend Coverage (1 files):**
  - `frontend/src/stores/compareStore.test.ts`

**E2E Coverage (2 files):**
  - `frontend/e2e/02-cart-persistence-merge.spec.ts`
  - `frontend/e2e/07-wishlist-compare.spec.ts`

---

### CF-05 — Checkout: Addresses & Shipping
- **Description**: Province/city selector, delivery address CRUD, postal code validation, and shipping method fee calculation.
- **Key Invariants**: Postal code format validated; city belongs to chosen province; shipping fee strictly computed from selected method.

**Backend Coverage (1 files):**
  - `backend/tests/Feature/Checkout/AddressTest.php`

**Frontend Coverage (0 files):**
  - _None tagged yet_

**E2E Coverage (2 files):**
  - `frontend/e2e/04-checkout-happy-path.spec.ts`
  - `frontend/e2e/07-wishlist-compare.spec.ts`

---

### CF-06 — Checkout: Allocation & Stock Hold
- **Description**: Atomic stock hold reservation, hold duration expiration, and automated background stock release on payment timeout.
- **Key Invariants**: No double-booking / overselling under concurrency; hold expires after configured window (e.g. 15-30m); release is idempotent.

**Backend Coverage (3 files):**
  - `backend/tests/Feature/Invariants/InventoryLedgerInvariantTest.php`
  - `backend/tests/Feature/Invariants/TimeBoundaryTest.php`
  - `backend/tests/Unit/Support/Money/AllocatorTest.php`

**Frontend Coverage (0 files):**
  - _None tagged yet_

**E2E Coverage (2 files):**
  - `frontend/e2e/04-checkout-happy-path.spec.ts`
  - `frontend/e2e/06-last-unit-race.spec.ts`

---

### CF-07 — Checkout: Coupons & Discounts
- **Description**: Coupon validation, fixed vs percentage calculation, order minimum threshold, per-user usage limits, and expiration.
- **Key Invariants**: Discount cannot exceed order total; expired/maxed coupons rejected; coupon usage marked consumed only upon successful payment.

**Backend Coverage (3 files):**
  - `backend/tests/Feature/Admin/Discounts/AdminDiscountTest.php`
  - `backend/tests/Feature/Checkout/CouponServiceTest.php`
  - `backend/tests/Feature/Invariants/TimeBoundaryTest.php`

**Frontend Coverage (0 files):**
  - _None tagged yet_

**E2E Coverage (2 files):**
  - `frontend/e2e/04-checkout-happy-path.spec.ts`
  - `frontend/e2e/06-last-unit-race.spec.ts`

---

### CF-08 — Checkout: Payment Gateway & Callback
- **Description**: Payment initiation, gateway redirection, callback verification, amount matching, and idempotent transaction recording.
- **Key Invariants**: Amount mismatch immediately fails payment and triggers security alert; duplicate callback is safe no-op; late success triggers re-reserve or refund flag.

**Backend Coverage (5 files):**
  - `backend/tests/Feature/Checkout/PaymentTest.php`
  - `backend/tests/Feature/Invariants/IdempotencyReplayTest.php`
  - `backend/tests/Feature/Invariants/TimeBoundaryTest.php`
  - `backend/tests/Feature/Messaging/SmsGatewaysTest.php`
  - `backend/tests/Feature/Ops/PaymentGatewayTest.php`

**Frontend Coverage (1 files):**
  - `frontend/src/features/checkout/redirectToGateway.test.ts`

**E2E Coverage (2 files):**
  - `frontend/e2e/04-checkout-happy-path.spec.ts`
  - `frontend/e2e/05-payment-retry-replay.spec.ts`

---

### CF-09 — Order Lifecycle & State Transitions
- **Description**: Order state machine: AwaitingPayment -> Paid -> Processing -> Shipped -> Delivered / Cancelled / Refunded, with full audit trail.
- **Key Invariants**: State transitions follow strict DAG (directed acyclic graph); invalid transitions rejected; all status mutations audit-logged.

**Backend Coverage (11 files):**
  - `backend/tests/Feature/Checkout/OrderPricingServiceTest.php`
  - `backend/tests/Feature/Checkout/PlaceOrderTest.php`
  - `backend/tests/Feature/Integrations/AgentOrderLookupTest.php`
  - `backend/tests/Feature/Integrations/AgentOrderNotesTest.php`
  - `backend/tests/Feature/Invariants/IdempotencyReplayTest.php`
  - `backend/tests/Feature/Invariants/OrderStateMachineInvariantTest.php`
  - `backend/tests/Feature/Orders/InvoiceTest.php`
  - `backend/tests/Feature/Orders/OrderDetailTest.php`
  - _...and 3 more files_

**Frontend Coverage (2 files):**
  - `frontend/src/features/orders/status.test.ts`
  - `frontend/src/features/orders/useOrderFilters.test.tsx`

**E2E Coverage (1 files):**
  - `frontend/e2e/09-admin-workflows.spec.ts`

---

### CF-10 — Inventory Ledger & Stock Integrity
- **Description**: Ledger-based stock adjustments: reserve, commit, release, and admin manual stock adjustments with reason tracking.
- **Key Invariants**: Reserved + Available = Total Stock; physical stock cannot drop below zero; every delta logged with causality.

**Backend Coverage (4 files):**
  - `backend/tests/Feature/Admin/Catalog/AdminListAndInventoryTest.php`
  - `backend/tests/Feature/Checkout/InventoryServiceTest.php`
  - `backend/tests/Feature/Invariants/InventoryLedgerInvariantTest.php`
  - `backend/tests/Feature/Messaging/StockAlertsTest.php`

**Frontend Coverage (0 files):**
  - _None tagged yet_

**E2E Coverage (1 files):**
  - `frontend/e2e/06-last-unit-race.spec.ts`

---

### CF-11 — Customer Feedback & Moderation
- **Description**: Product reviews, star ratings, question & answer threads, admin moderation queue (approve/reject/edit).
- **Key Invariants**: Unapproved reviews/questions hidden from public; approved reviews update product aggregate rating; admin actions audit-logged.

**Backend Coverage (11 files):**
  - `backend/tests/Feature/Integrations/AdminDraftsReviewTest.php`
  - `backend/tests/Feature/Reviews/helpers.php`
  - `backend/tests/Feature/Reviews/PublicReviewListTest.php`
  - `backend/tests/Feature/Reviews/QaTest.php`
  - `backend/tests/Feature/Reviews/ReviewEligibilityTest.php`
  - `backend/tests/Feature/Reviews/ReviewImagesTest.php`
  - `backend/tests/Feature/Reviews/ReviewModerationTest.php`
  - `backend/tests/Feature/Reviews/ReviewNotificationsTest.php`
  - _...and 3 more files_

**Frontend Coverage (0 files):**
  - _None tagged yet_

**E2E Coverage (1 files):**
  - `frontend/e2e/08-review-moderation.spec.ts`

---

### CF-12 — Blog, CMS & SEO Infrastructure
- **Description**: Blog post creation with structured content blocks, comments, XML sitemaps, robots.txt, 301 URL redirects, and JSON-LD schema.
- **Key Invariants**: Draft posts inaccessible to guests; 301 redirects preserve query parameters; structured data valid Schema.org format.

**Backend Coverage (8 files):**
  - `backend/tests/Feature/Blog/BlogAdminApiTest.php`
  - `backend/tests/Feature/Blog/BlogPublicApiTest.php`
  - `backend/tests/Feature/Seo/FoundationTest.php`
  - `backend/tests/Feature/Seo/RedirectTest.php`
  - `backend/tests/Feature/Seo/SeoAuditCommandTest.php`
  - `backend/tests/Feature/Seo/SeoMetaResolverTest.php`
  - `backend/tests/Feature/Seo/SitemapAndFeedTest.php`
  - `backend/tests/Feature/Seo/SpaShellTest.php`

**Frontend Coverage (6 files):**
  - `frontend/src/components/common/Seo.test.tsx`
  - `frontend/src/features/blog/admin.test.tsx`
  - `frontend/src/features/blog/blog.test.tsx`
  - `frontend/src/features/checkout/redirectToGateway.test.ts`
  - `frontend/src/features/orders/useOrderFilters.test.tsx`
  - `frontend/src/lib/seo.test.ts`

**E2E Coverage (2 files):**
  - `frontend/e2e/09-admin-workflows.spec.ts`
  - `frontend/e2e/11-blog-seo.spec.ts`

---

### CF-17 — Outbound Webhooks: Outbox, Signing & Delivery
- **Description**: Webhook event mapping with data minimization, Stripe-style HMAC-SHA256 signing, concurrency lease-locking outbox dispatch, backoff retries, and SSRF defense.
- **Key Invariants**: Events minimized without PII; timestamps within 300s tolerance; dual-secret rotation supported; endpoints protected by SSRF URL guard; delivery failures back off and auto-disable after threshold.

**Backend Coverage (18 files):**
  - `backend/tests/Feature/Integrations/AdminDraftsReviewTest.php`
  - `backend/tests/Feature/Integrations/AgentCatalogToolsTest.php`
  - `backend/tests/Feature/Integrations/AgentDraftsTest.php`
  - `backend/tests/Feature/Integrations/AgentForbiddenSurfaceTest.php`
  - `backend/tests/Feature/Integrations/AgentOpsToolsTest.php`
  - `backend/tests/Feature/Integrations/AgentOrderLookupTest.php`
  - `backend/tests/Feature/Integrations/AgentOrderNotesTest.php`
  - `backend/tests/Feature/Integrations/ApiClientAdminApiTest.php`
  - _...and 10 more files_

**Frontend Coverage (1 files):**
  - `frontend/src/features/integrations/integrations.test.tsx`

**E2E Coverage (1 files):**
  - `frontend/e2e/13-integrations-drafts.spec.ts`

---

### CF-23 — Search Upgrade: Meilisearch & Hybrid Fallback
- **Description**: Meilisearch search engine adapter, hybrid manager with database fallback, Unicode normalization & synonyms, outbox-driven asynchronous indexing, zero-downtime swap reindexing, circuit breaker, privacy filtering for search query logging, golden-query relevance evaluation suite, and admin search status, operations, and analytics dashboard.
- **Key Invariants**: Database remains 100% authoritative for publication status, price, stock, discounts; candidate ID limit $\le 1000$; zero network calls during HTTP requests; automatic graceful fallback on Meilisearch timeout/5xx; sensitive PII (phones, national IDs, card numbers, IBANs) excluded from search logs.

**Backend Coverage (6 files):**
  - `backend/tests/Unit/Search/MeiliClientTest.php`
  - `backend/tests/Unit/Search/SearchDocumentBuildersTest.php`
  - `backend/tests/Unit/Search/SearchIndexNamesTest.php`
  - `backend/tests/Feature/Search/SearchIndexingPipelineTest.php`
  - `backend/tests/Feature/Search/SearchHybridEngineTest.php`
  - `backend/tests/Feature/Search/SearchSynonymsAndEvaluationTest.php`
  - `backend/tests/Feature/Search/AdminSearchEndpointsTest.php`

**Frontend Coverage (1 files):**
  - `frontend/src/pages/admin/AdminSearchPage.test.tsx`

**E2E Coverage (1 files):**
  - `frontend/e2e/16-search-engine.spec.ts`

---


### CF-18 — Agent Tool API & Human-Approved Drafts
- **Description**: Scoped API client authentication, rate-limited agent catalog and orders lookup with timing equalization, untrusted text wrapper, and drafts human-in-the-loop review workflow.
- **Key Invariants**: Global kill switch disables all agent and webhook operations; agent mutations prohibited on money/inventory/orders/coupons/roles; all agent proposals require admin review via drafts queue.

**Backend Coverage (17 files):**
  - `backend/tests/Feature/Integrations/AdminDraftsReviewTest.php`
  - `backend/tests/Feature/Integrations/AgentCatalogToolsTest.php`
  - `backend/tests/Feature/Integrations/AgentDraftsTest.php`
  - `backend/tests/Feature/Integrations/AgentForbiddenSurfaceTest.php`
  - `backend/tests/Feature/Integrations/AgentOpsToolsTest.php`
  - `backend/tests/Feature/Integrations/AgentOrderLookupTest.php`
  - `backend/tests/Feature/Integrations/AgentOrderNotesTest.php`
  - `backend/tests/Feature/Integrations/ApiClientAdminApiTest.php`
  - _...and 9 more files_

**Frontend Coverage (2 files):**
  - `frontend/src/features/integrations/integrations.test.tsx`
  - `frontend/src/features/returns/__tests__/useReturnDraftStore.test.ts`

**E2E Coverage (1 files):**
  - `frontend/e2e/13-integrations-drafts.spec.ts`

---

### CF-23 — Search Upgrade: Meilisearch & Hybrid Fallback
- **Description**: Meilisearch search engine adapter, hybrid manager with database fallback, Unicode normalization & synonyms, outbox-driven asynchronous indexing, zero-downtime swap reindexing, circuit breaker, privacy filtering for search query logging, golden-query relevance evaluation suite, and admin search status, operations, and analytics dashboard.
- **Key Invariants**: Database remains 100% authoritative for publication status, price, stock, discounts; candidate ID limit $\le 1000$; zero network calls during HTTP requests; automatic graceful fallback on Meilisearch timeout/5xx; sensitive PII (phones, national IDs, card numbers, IBANs) excluded from search logs.

**Backend Coverage (6 files):**
  - `backend/tests/Unit/Search/MeiliClientTest.php`
  - `backend/tests/Unit/Search/SearchDocumentBuildersTest.php`
  - `backend/tests/Unit/Search/SearchIndexNamesTest.php`
  - `backend/tests/Feature/Search/SearchIndexingPipelineTest.php`
  - `backend/tests/Feature/Search/SearchHybridEngineTest.php`
  - `backend/tests/Feature/Search/SearchSynonymsAndEvaluationTest.php`
  - `backend/tests/Feature/Search/AdminSearchEndpointsTest.php`

**Frontend Coverage (1 files):**
  - `frontend/src/pages/admin/AdminSearchPage.test.tsx`

**E2E Coverage (1 files):**
  - `frontend/e2e/16-search-engine.spec.ts`

---


