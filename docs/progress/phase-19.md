# Phase 19 — Returns (RMA), Partial Refunds & Refund Receipts Progress

**Branch**: `feat/phase-19-returns-refunds`  
**Started**: 2026-10-29  
**Status**: COMPLETED (100% — All Milestones M0–M6 Green)  

---

## 1. Skills Evidence Table

| Skill | Verified Status | Location / Point of Use | Evidence / Purpose |
| :--- | :--- | :--- | :--- |
| `task-observer` | FOUND | Progress tracking (`docs/progress/phase-19.md`) | Tracking milestone progress, recording audit findings, transitions and verification |
| `git-workflow` | FOUND | Branch `feat/phase-19-returns-refunds` | Atomic conventional commits, explicit staging, branch lifecycle |
| `laravel-tdd` | FOUND | `backend/tests/Feature/Returns/`, `backend/tests/Unit/Returns/` | Pest tests written FIRST before any domain or controller code (125 tests, 6,269 assertions) |
| `db-optimizer` | FOUND | Migrations, indexes, lock order, query budgets | MySQL index designs, order→payment→return→refund lock order, N+1 budgets, single restock unique key |
| `rest-api-expert` | FOUND | Customer and Admin RMA endpoints | RESTful status transitions, clean envelopes, error codes, Idempotency-Key |
| `ui-ux-pro-max` | FOUND | Customer return wizard & admin RMA inspection UI | Multi-step accessible wizard, debounced live preview, RTL layout, status badges |
| `emil-kowalski-ui` | FOUND | Step transitions, dialogs, toasts | Smooth transitions, subtle feedback, reduced motion support |

---

## 2. Baseline Audit Findings

1. **Orders & Order Items (`orders`, `order_items`)**:
   - `order_items` stores pricing snapshots (`line_subtotal`, `line_discount`, `coupon_discount`, `tax_amount`, `line_total`).
   - `line_total` equals the exact amount the customer paid for that line: discount subtracted, allocated coupon subtracted, allocated tax included.
   - Invariant holds: $\sum \text{line\_total} + \text{shipping\_total} = \text{grand\_total}$.
   - Need to add `is_returnable` (boolean default true) and `return_window_days` (tinyint nullable) to `products`.
   - `PlaceOrderAction` must snapshot these into `order_items.returnable_snapshot` and `order_items.return_window_days_snapshot`.

2. **Delivery Timestamp**:
   - `shipments.delivered_at` exists.
   - `orders` currently lacks `delivered_at`. We will add `delivered_at` to `orders` and set it in `TransitionOrderStatusAction` when moving to `OrderStatus::Delivered`, and backfill from `shipments.delivered_at` or `order_status_histories`.

3. **Payments & Gateways (`PaymentGatewayInterface`)**:
   - `PaymentGatewayInterface::refund()` currently throws `never`.
   - We will introduce `supportsRefund(): bool` and `refund(Payment $payment, int $amount, ?string $reason): array`.
   - `MockPaymentGateway` will implement `refund()` for local/e2e testing.
   - `ZarinPalPaymentGateway` returns `supportsRefund() = false`, properly routing redirect-only payment gateways into the `manual_pending` workflow.

4. **Inventory Restock & Idempotency**:
   - `InventoryService::restock()` increments stock and triggers back-in-stock alerts.
   - We will add `return_item_id` to `inventory_transactions` with a UNIQUE index on `(return_item_id, type)` so an item can never be restocked twice.

5. **Refund Ledger & Caps**:
   - Single pure deterministic class `RefundCalculator` for all money calculations.
   - `RefundLedger` guarantees under `lockForUpdate` that $\sum \text{refunds} \le \text{payment.amount}$.
   - Order transitions to `refunded` only when $\sum \text{succeeded refunds} = \text{payment.amount}$.

---

## 3. Milestone Checklist

- [x] **M0 — Foundation: Policy, Schema, Calculator, Ledger**
  - [x] Configuration `config/returns.php` & settings allow-list (`returns.enabled`, `returns.window_days`, `returns.policy_text`).
  - [x] Permissions `returns.view`, `returns.process`, `returns.refund`, `refunds.view` seeded into `AdminPermissions`.
  - [x] Migrations: `products`, `order_items`, `orders`, `payments`, `return_requests`, `return_items`, `return_images`, `return_status_histories`, `refunds`, `inventory_transactions`.
  - [x] Enums: `ReturnStatus`, `RefundStatus`, `ReturnReason`, `ReturnCondition`, `InspectionResult`, `RestockDisposition`, `DeductionReason`.
  - [x] Action: `TransitionReturnStatusAction`.
  - [x] Service: `RefundCalculator` (pure deterministic math + 500-iteration property tests).
  - [x] Service: `RefundLedger` (reserve, markSucceeded, markFailed, caps, concurrency locks).
  - [x] Health & environment checks: `env:check` & `ops:check` extensions.
  - [x] Full TDD suite for M0 (96 tests, 6,057 assertions passing).

- [x] **M1 — Customer Return Flow (Backend)**
  - [x] `ReturnEligibilityService` with machine codes and localized customer error messages.
  - [x] Endpoints: `/orders/{number}/returnable`, `/returns` (create draft), `/returns/{number}/images`, `/returns/{number}/submit`, `/returns`, `/returns/{number}`, `/returns/{number}/cancel`, `/returns/{number}/shipment`.
  - [x] Idempotency-Key protection on draft creation and submission.
  - [x] Image upload via `ImageProcessor` profile `return` with sanitization and validation.
  - [x] Housekeeping commands: `returns:prune-drafts`, `returns:expire-stale`.
  - [x] Order detail integration (`refunded_total`, `refund_state`, `returns[]`, `can_request_return`).
  - [x] Full TDD suite for M1 (13 tests, 97 assertions).

- [x] **M2 — Admin Processing, Inspection & Restock**
  - [x] Admin endpoints: `/admin/returns` (list, counts, filters), `/admin/returns/{number}` (detail).
  - [x] Transitions: `/approve`, `/reject`, `/mark-received`, `/refund-preview` (pure, no side-effects), `/inspect`, `/close`, `/cancel`, `/admin-note`.
  - [x] Server-side `allowed_actions` based on role permissions and state machine.
  - [x] Atomic inspection with single restock, sales_count decrement, and ledger reservation.
  - [x] Customer high return rate calculation and flag (`CustomerReturnRateCalculator`).
  - [x] Full TDD suite for M2 (9 tests, 78 assertions).

- [x] **M3 — Refund Execution, Order Integration, Reporting, Notifications**
  - [x] Refund execution: `POST /admin/returns/{number}/refund/execute`, `POST /admin/refunds/{id}/complete-manual`, `POST /admin/refunds/{id}/retry`, `POST /admin/refunds/{id}/cancel`.
  - [x] Admin refunds list: `GET /admin/refunds`, `GET /admin/refunds/{id}`.
  - [x] Goodwill refunds: `POST /admin/orders/{number}/goodwill-refunds`.
  - [x] Customer receipt: `GET /returns/{number}/receipt` with owner authorization checks.
  - [x] Dashboard metrics: `refunds_total`, `net_revenue` with period deltas in `DashboardSummaryService`.
  - [x] Notifications: `ReturnApprovedNotification`, `ReturnRejectedNotification`, `ReturnReceivedNotification`, `RefundCompletedNotification`, `ReturnClosedNotification` (Database, Mail, SMS channels).
  - [x] Domain events: `ReturnRequested`, `ReturnApproved`, `RefundCompleted`.
  - [x] Full TDD suite for M3 (7 tests, 37 assertions, 125 total returns assertions passing).

- [x] **M4 — Frontend: Customer**
  - [x] Order detail return button with eligibility blocker tooltips, refund badges, and returns list.
  - [x] Returns list (`/account/returns`) and return detail (`/account/returns/:number`).
  - [x] Multi-step return wizard (`/orders/:number/return`) with Zustand draft store, accessible file upload, and validation.
  - [x] Shipment tracking entry and printable return receipt (`/account/returns/:number/receipt`).
  - [x] Frontend unit & component tests passing, RTL checked without physical classes, TypeScript strict check clean.

- [x] **M5 — Frontend: Admin**
  - [x] Admin returns queue (`/admin/returns`) with status tabs, search, and stale highlighting.
  - [x] Admin return detail with action panel, approve/reject/receive dialogs, and inspection form.
  - [x] Live refund preview debounced with `aria-live` polite feedback.
  - [x] Refund execution and manual refund completion modal with external reference validation.
  - [x] Admin refunds list (`/admin/refunds`), goodwill refund dialog, product editor returnable controls, settings kill switch.
  - [x] Frontend unit & component tests passing (142/142 tests passing, 0 RTL violations).

- [x] **M6 — Hardening, E2E, CI, Docs, Final Verification**
  - [x] Security sweeps: IDOR prevention, mass assignment protection, upload attacks sanitization, state-machine invariants.
  - [x] Playwright E2E suite (`frontend/e2e/15-returns-refunds.spec.ts`) tagged `@cf-21`, `@cf-22`.
  - [x] Critical Flows Matrix updated (`docs/testing/critical-flows.md`) for CF-19, CF-20, CF-21, CF-22.
  - [x] Comprehensive documentation in `docs/returns/` (`README.md`, `policy.md`, `refund-ledger.md`, `calculator.md`, `operations-runbook.md`, `api.md`, `findings.md`).
  - [x] Universal verification and test suites passing (125 Returns backend tests, 142 frontend tests, 0 RTL violations).
