# Returns (RMA), Partial Refunds & Refund Receipts

## Overview

The Returns & Refunds subsystem provides a complete, resilient, and auditable Return Merchandise Authorization (RMA) and financial refund workflow tailored for high-volume e-commerce.

Built upon Phase 12 (Full Refunds), Phase 19 introduces:
- **Customer Return Wizard**: Multi-step, accessible, mobile-first return requests with evidence upload and parcel tracking.
- **Admin RMA Queue & Technical Inspection**: Granular per-item condition evaluation, disposition routing (restock vs. quarantine/scrap), and custom deductions.
- **Pure Deterministic Refund Calculator**: Single source of mathematical truth for line item refunds, proportional discounts, coupon allocations, and tax adjustments.
- **Refund Ledger with Concurrency Invariant**: An immutable double-entry ledger that guarantees under pessimistic database locking that cumulative refunds never exceed the original payment amount:
  $$\sum \text{committed refunds} \le \text{payment.amount}$$
- **Gateway & Manual Execution**: Native integration with automated gateways (Mock/supported) alongside a secure manual payout workflow that strictly prohibits recording sensitive banking numbers (16-digit PANs or bank IBANs).
- **Auditability & Customer Receipts**: Printable, verifiable refund receipts with localized date formatting, timeline stepper, and multi-channel notifications (Database, Mail, SMS).

---

## State Machine Architecture

### Return Request Lifecycle (`return_requests.status`)

```mermaid
stateDiagram-v2
    [*] --> requested : Customer submits draft
    requested --> approved : Admin approves RMA
    requested --> rejected : Admin rejects request
    requested --> cancelled : Customer cancels request
    
    approved --> shipped_by_customer : Customer enters tracking code
    approved --> received : Warehouse receives parcel directly
    shipped_by_customer --> received : Warehouse receives parcel
    
    received --> inspected : Technical inspection completed
    inspected --> completed : Refund issued (Full / Partial)
    inspected --> closed : Denied post-inspection / Closed without refund
    
    approved --> closed : Stale (>14 days without shipment)
    rejected --> [*]
    cancelled --> [*]
    completed --> [*]
    closed --> [*]
```

### Refund Transaction Lifecycle (`refunds.status`)

```mermaid
stateDiagram-v2
    [*] --> pending : Reserved in Ledger
    pending --> manual_pending : Gateway lacks refund API (Manual payout required)
    pending --> completed : Gateway refund succeeds
    pending --> failed : Gateway refund rejected
    
    manual_pending --> completed : Admin inputs bank payment reference
    manual_pending --> cancelled : Admin cancels manual payout
    
    failed --> pending : Admin retries refund
    failed --> cancelled : Admin terminates refund attempt
    
    completed --> [*]
    cancelled --> [*]
```

---

## Core Invariants

1. **Refund Cap Invariant**: Under pessimistic row-level locking (`lockForUpdate`), total reserved and succeeded refunds for an order/payment can never exceed `payments.amount`.
2. **Single-Restock Invariant**: Every restocked item is tracked in `inventory_transactions` with a UNIQUE constraint on `(return_item_id, type)`. Restock can never occur more than once, preventing stock inflation.
3. **Banking Privacy Invariant**: Refunds are routed exclusively back to the original payment channel. Backend validation rejects any manual reference containing 16-digit card numbers or bank IBANs (`IR...`).
4. **Phase 12 Backward Compatibility**: Full refund actions (`RefundOrderAction`, `RefundPaymentAction`) continue to function seamlessly, using the `RefundLedger` under the hood.

---

## Directory Navigation

- [Return Policy & Eligibility](policy.md)
- [Refund Ledger Specification](refund-ledger.md)
- [Deterministic Refund Calculator](calculator.md)
- [Operations & Warehouse Runbook](operations-runbook.md)
- [API Reference](api.md)
- [Architecture Findings & Decisions](findings.md)
