# Architectural Findings & Engineering Decisions

## 1. Challenge: Non-Disruptive Extension of Phase 12 Full Refunds

**Observation**: Phase 12 implemented complete order cancellations and full refunds via `RefundOrderAction` and `RefundPaymentAction`. A naive implementation of partial refunds could have broken existing cancellation tests and workflows.

**Decision & Resolution**:
- The new `refunds` table and `RefundLedger` became the universal financial engine for all refunds.
- `RefundOrderAction` and `RefundPaymentAction` were preserved in their full interface and behavior, but internally delegated to the `RefundLedger` with `type = 'full'`.
- All Phase 12 tests continue to pass 100% without modification.

---

## 2. Challenge: Preventing Duplicate Restocking During Inspections

**Observation**: If a warehouse technician inspects a multi-item return, network timeouts or double-clicking could trigger duplicate restock inventory transactions, inflating available stock artificially.

**Decision & Resolution**:
- Added `return_item_id` foreign key column to `inventory_transactions`.
- Added a database UNIQUE index on `(return_item_id, type)`:
  ```php
  $table->unique(['return_item_id', 'type'], 'inv_return_item_type_unique');
  ```
- Before calling `InventoryService::restock()`, the system checks whether an inventory transaction already exists for this return item. Even under concurrent requests, MySQL's unique constraint prevents double-crediting inventory.

---

## 3. Challenge: Gateway Refund API Absence on Legacy Redirect Gateways

**Observation**: Some regional or redirect-based payment gateways (e.g., ZarinPal adapter) do not expose an automated REST API refund endpoint. Attempting to call an automated refund API would fail or create phantom records.

**Decision & Resolution**:
- Added `PaymentGatewayInterface::supportsRefund(): bool`.
- `MockPaymentGateway` returns `true` for deterministic CI and automated testing.
- `ZarinPalPaymentGateway` returns `false`.
- When a refund is initiated on an order paid through a non-refundable gateway adapter, `RefundExecutor` immediately routes the refund to `manual_pending` status and triggers an accounting notification, cleanly segregating automated vs. human-operated payouts.

---

## 4. Challenge: PCI-DSS Compliance & Card/IBAN Data Leakage

**Observation**: When processing manual payouts, operational staff might instinctively paste customer credit/debit card numbers or bank account IBANs into reference fields, risking PCI-DSS non-compliance and PII leakage.

**Decision & Resolution**:
- Enforced strict regex sanitization on both frontend forms and backend form requests (`CompleteManualRefundRequest`).
- Form validation rejects any input matching 16-digit PAN card numbers or IBAN account formats (e.g., `IR` followed by 24 digits).
- Payout references must only contain official banking settlement tracking codes (e.g., `REF-...`, `TXN-...`).

---

## 5. Challenge: Real-Time Preview Without Premature Mutations

**Observation**: Warehouse technicians adjusting accepted quantities and damage deductions need to view the live calculated refund breakdown before committing.

**Decision & Resolution**:
- Designed `/api/v1/admin/returns/{number}/refund-preview` as a pure, side-effect-free endpoint that executes `RefundCalculator` in-memory.
- On the frontend (`AdminReturnDetailPage`), inputs are debounced by 300ms, and calculated totals are updated with `aria-live="polite"` so screen-reader users are immediately aware of changing refund sums.
