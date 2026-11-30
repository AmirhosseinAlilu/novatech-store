# Pure Deterministic Refund Calculator

## 1. Principles & Mathematical Specification

The `RefundCalculator` (`App\Services\Returns\RefundCalculator`) is a pure deterministic service responsible for calculating exact refund figures. It performs no database queries, touches no global state, and has zero side-effects.

All monetary amounts are represented as integer USD cents to completely eliminate floating-point precision loss.

---

## 2. Line Item Share Formulation

When an order item is purchased, the actual price paid by the customer after product discounts and allocated coupon shares is stored in `order_items.line_total`.

For an accepted return quantity $q_{\text{accepted}}$ out of ordered quantity $Q$:
$$\text{Item Unit Paid} = \left\lfloor \frac{\text{line\_total}}{Q} \right\rfloor$$
$$\text{Line Refund Base} = \text{Item Unit Paid} \times q_{\text{accepted}}$$

If $q_{\text{accepted}} = Q$ (all units returned), the base refund equals the exact `line_total` without rounding drift.

---

## 3. Shipping Refund Formulation

Shipping fee refunds depend on the reason category:
- If return reason is customer-originated (`regret`, `wrong_selection`), shipping refund is $0$.
- If return reason is merchant fault (`defective`, `mismatched`, `damaged_in_transit`, `counterfeit`):
  - **Full Return**: If all delivered items in the order are returned and accepted:
    $$\text{Shipping Refund} = \text{Order Shipping Total}$$
  - **Partial Return**: Proportional to the value share of accepted items:
    $$\text{Shipping Refund} = \left\lfloor \text{Order Shipping Total} \times \frac{\sum \text{Accepted Line Refunds}}{\sum \text{Order Items Total}} \right\rfloor$$

---

## 4. Deductions Formulation

During technical inspection, inspectors may record deductions (e.g., missing original packaging, damaged retail box, customer wear-and-tear):
$$\text{Total Deductions} = \sum_{d \in \text{Deductions}} d.\text{amount}$$

The deduction cannot reduce the gross refund below zero:
$$\text{Net Payable Refund} = \max\left(0, \text{Gross Refund} - \text{Total Deductions}\right)$$

---

## 5. Property Testing Proofs

The calculator is validated by `RefundCalculatorPropertyTest` executing 500 randomized parameter vectors (random quantities, prices, discounts, coupons, shipping costs, and deduction combinations):
- **Non-negativity**: $\text{Net Payable Refund} \ge 0$.
- **Subtotal Cap**: $\text{Items Refund} \le \text{Order Items Total}$.
- **Grand Cap**: $\text{Net Payable Refund} \le \text{Order Grand Total}$.
- **Monotonicity**: Increasing accepted quantity strictly increases or maintains net refund.
- **Deduction Clamping**: Deductions exceeding gross refund result in exactly `$0.00` (`0` cents) payable, never negative.
