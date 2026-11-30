# Refund Ledger & Financial Integrity

## 1. Overview & Double-Entry Principles

The `refunds` ledger provides a tamper-proof audit trail for every monetary reimbursement issued in the platform. Every penny refunded to a customer—whether originating from an RMA technical inspection, a goodwill gesture, or a Phase 12 full order cancellation—must be recorded as an immutable row in the `refunds` table.

---

## 2. Concurrency Control & Cap Invariance

### The Mathematical Guarantee
At all times, for any order $O$ with successful payment $P$:
$$\sum \text{Refunds}_{\text{reserved \& completed}}(P) \le P.\text{amount}$$

### Concurrency Lock Order
To completely prevent deadlocks and race conditions during simultaneous return inspections or cancellation webhooks, a strict acquisition order is enforced:
1. `orders` row locked (`SELECT ... FOR UPDATE`)
2. `payments` row locked (`SELECT ... FOR UPDATE`)
3. `return_requests` row locked (`SELECT ... FOR UPDATE`)
4. Aggregate query on `refunds` (`WHERE payment_id = ? AND status IN ('pending', 'manual_pending', 'completed') FOR UPDATE`)

If $\sum + \text{new\_amount} > P.\text{amount}$, the ledger rejects the reservation with `RefundCapExceededException`, completely preventing overdrafts and duplicate payouts.

---

## 3. Refund Types & Gateway Execution

### Refund Types (`refunds.type`)
- `return` (RMA Return Refund): Originates from an accepted RMA request.
- `goodwill` (Goodwill / Compensation Credit): Issued by admin to appease a customer (e.g., shipping delay, customer retention).
- `full` (Full Order Cancellation Refund): Initiated during pre-shipment cancellation or full order return.

### Gateway Support Routing
When a refund is committed, `RefundExecutor` inspects the gateway driver:
1. **Automated Refund** (`PaymentGatewayInterface::supportsRefund() === true`):
   - The gateway's `refund()` API is invoked.
   - On success: `status` becomes `completed`, and gateway reference is logged.
   - On failure: `status` becomes `failed`, allowing admin retry or fallback to manual.
2. **Manual Payout** (`PaymentGatewayInterface::supportsRefund() === false` or `is_manual = true`):
   - Redirect/manual-settlement gateway adapters (e.g., ZarinPal adapter) that do not expose public API refund endpoints trigger manual execution (`supportsRefund() === false`).
   - The transaction enters `manual_pending`.
   - The finance department performs the transfer via bank portal and inputs the external bank transaction ID (`external_reference`).
   - The system transitions the refund to `completed`.

---

## 4. Banking Data Protection Invariant

To ensure PCI-DSS compliance and prevent PII leakage:
- The system **never** collects, asks for, or stores customer card numbers (16 digits) or bank IBANs (`IR...`).
- Manual payout references (`external_reference`) are validated via strict regex:
  ```php
  // Both backend validator and frontend reject 16-digit cards and IBAN formats
  if (preg_match('/^\d{16}$/', $cleaned)) {
      throw ValidationException::withMessages(['external_reference' => 'Entering bank card numbers is strictly prohibited.']);
  }
  if (preg_match('/^IR\d{24}$/i', $cleaned)) {
      throw ValidationException::withMessages(['external_reference' => 'Entering IBANs is strictly prohibited.']);
  }
  ```
- All refunds return strictly to the original payment authority or source account through merchant banking portals.

---

## 5. Order State Synchronization

- When $\sum \text{completed refunds} = P.\text{amount}$:
  - `orders.status` transitions to `OrderStatus::Refunded`.
  - `orders.payment_status` transitions to `PaymentStatus::Refunded`.
- When $0 < \sum \text{completed refunds} < P.\text{amount}$:
  - `orders.payment_status` transitions to `PaymentStatus::PartiallyRefunded`.
  - The main order status remains `delivered` (or whatever milestone it reached).
