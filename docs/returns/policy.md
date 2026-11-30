# Return Policy & Eligibility Specification

## 1. Store Return Policy

The store enforces a customer-friendly yet strictly controlled return window designed to protect merchant cashflow and inventory integrity.

### Default Policy Rules
- **Return Window**: Default is 7 days from physical delivery (`shipments.delivered_at` or `orders.delivered_at`). Configurable globally via `returns.window_days` or per-product via `products.return_window_days`.
- **Product Returnability**: Products are returnable by default (`products.is_returnable = true`), except for hygiene products, perishable goods, or digital downloads.
- **Snapshot Immutability**: At order placement (`PlaceOrderAction`), `is_returnable` and `return_window_days` are snapshotted into `order_items.returnable_snapshot` and `order_items.return_window_days_snapshot`. Changes to catalog products do not affect previously placed orders.
- **Order Status Requirement**: Returns can only be initiated for orders in the `delivered` status.
- **Quantity Constraints**: Returned quantity cannot exceed the remaining delivered quantity (`quantity - already_returned_quantity`).

---

## 2. Machine Error Codes & Customer Messages

The `ReturnEligibilityService` returns deterministic, machine-readable failure reasons accompanied by customer-facing explanations:

| Error Code | HTTP Status | Customer Explanation | Description |
| :--- | :--- | :--- | :--- |
| `ORDER_NOT_DELIVERED` | 422 | This order has not been delivered yet. Only delivered orders are eligible for return. | Order status is not `delivered`. |
| `WINDOW_EXPIRED` | 422 | The return window for this item has expired ({N} days after delivery). | The return window elapsed since delivery. |
| `NON_RETURNABLE_ITEM` | 422 | This item is not eligible for return under hygiene or store policy. | `returnable_snapshot` is false. |
| `ALREADY_RETURNED` | 422 | All purchased units of this item have already been returned or have an active return request. | All units already returned or in active RMA. |
| `RETURNS_DISABLED` | 503 | Return submissions are temporarily disabled. | Kill switch `returns.enabled` is false. |
| `ACTIVE_REQUEST_EXISTS`| 422 | An active return request already exists for this order. | Prevent duplicate pending requests. |

---

## 3. Shipping Fee Refund Policy

- **Customer's Choice / Buyer Remorse** (`regret`, `wrong_selection`):
  - Return shipping is the customer's responsibility.
  - Original shipping cost is **not** refunded.
- **Merchant Fault / Product Defect** (`damaged_in_transit`, `defective`, `mismatched`, `counterfeit`):
  - Store absorbs return shipping.
  - If **all** delivered items in an order are returned and accepted, the original shipping total is refunded in full.
  - If a **partial** return occurs, shipping is refunded proportionally based on the value share of the accepted items relative to the delivered order items total.

---

## 4. Return Reasons & Evidence Requirements

Customers must select one of the standardized return reasons (`ReturnReason` enum):

1. `defective` (Defective / Malfunctioning) — Photo / Video evidence mandatory.
2. `damaged_in_transit` (Damaged in Transit) — Photo of outer packaging & item mandatory.
3. `mismatched` (Item Does Not Match Listing) — Photo of product label / model code mandatory.
4. `counterfeit` (Authenticity Concern) — Explanation & photos required.
5. `missing_parts` (Missing Parts or Accessories) — Photo of package contents required.
6. `wrong_selection` (Ordered Wrong Item) — Product must be unopened with unbroken seal.
7. `regret` (Changed Mind) — Product must be in pristine condition with original tags.
