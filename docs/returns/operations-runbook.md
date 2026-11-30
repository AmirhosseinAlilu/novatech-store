# Operations & Warehouse Runbook

## 1. Warehouse Intake & Parcel Receiving

1. **Parcel Arrival**:
   - Locate the RMA number on the shipping package or scan the customer's return tracking code (`return_tracking_code`).
   - Navigate to `/admin/returns` and search by tracking code or return number (`RET-...`).
   - Click **Mark Received** (`POST /admin/returns/{number}/mark-received`).
   - This moves the return request into `received` status and automatically alerts the customer via SMS that their package safely arrived at the fulfillment center.

---

## 2. Technical Inspection Procedure

1. **Visual & Functional Inspection**:
   - Open the parcel at the technical review bench.
   - Verify contents against the customer's submitted items and uploaded evidence photos.
   - For each item, select:
     - **Condition**: `unopened` (Unopened / Factory Sealed), `opened_unused` (Opened, Unused), `used` (Used), `damaged` (Damaged / Defective).
     - **Accepted Quantity**: Number of units eligible for refund.
     - **Inspection Result**: `accepted` (Approved for refund) or `rejected` (Rejected).
     - **Disposition**:
       - `restock`: Item is pristine or resealable. Will be automatically returned to available warehouse stock.
       - `quarantine`: Item requires secondary testing or manufacturer review.
       - `scrap`: Item is defective/destroyed and must be recycled or discarded.
       - `return_to_customer`: Request rejected; item will be sent back to the customer.

2. **Deductions**:
   - If retail packaging is torn or accessory missing, select deduction reason (e.g., `damaged_packaging`, `missing_accessories`) and enter deduction amount in USD cents.
   - Observe live debounced refund breakdown preview.

3. **Submitting Inspection**:
   - Click **Submit Inspection & Calculate Refund**.
   - The system atomically reserves the calculated amount in the refund ledger, decrements product `sales_count`, and restocks items with `disposition = restock`.
   - **Guaranteed Single-Restock**: The database unique constraint prevents duplicate inventory transactions if the page is refreshed or submitted concurrently.

---

## 3. Financial Execution & Payouts

### Automated Gateways
If the customer originally paid through a gateway supporting online refunds:
- Click **Execute Gateway Refund**.
- The gateway adapter invokes the gateway API and immediately returns transaction reference.

### Manual Payout Processing
If the gateway lacks an automated refund API or was flagged for manual accounting:
1. Status displays `manual_pending` (Pending Manual Payout).
2. The accounting team logs into the merchant banking portal.
3. Locate the original transaction reference and execute the reverse payment to the customer's source account.
4. Obtain the bank transfer receipt ID (e.g., `REF-98765432`).
5. In `/admin/returns/:number`, click **Record Manual Refund**.
6. Enter the bank reference code in `external_reference`.
   - **CRITICAL**: Do NOT enter the customer's 16-digit card number or IBAN. The form and backend validator will reject these inputs.
7. Click **Confirm & Complete Manual Refund**.

---

## 4. Stale Returns Housekeeping

- Returns in `approved` status awaiting customer shipment for more than 14 days are flagged as **Stale** with a clock badge.
- Automated cron job `php artisan returns:expire-stale` automatically closes stale returns past the configured expiration threshold.
- Draft returns not submitted within 48 hours are automatically purged by `php artisan returns:prune-drafts`.
