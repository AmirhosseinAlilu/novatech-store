# Incident Runbook: Payment Gateway Failures

## 1. Symptoms & Alerts
- Elevated number of orders stuck in `awaiting_payment`.
- Customer support reports bank/card charge succeeded without updating order status.
- Store logs contain `CRITICAL payment amount mismatch` or gateway initiation warnings.

## 2. Triage & Diagnostics

1. **Inspect Store Payment Logs**:
   ```bash
   tail -n 50 /var/www/shop/shared/storage/logs/shop-*.log
   ```
2. **Verify Gateway Status & Response Codes**:
   - Confirm upstream gateway reachability.
   - Check adapter configuration in `docs/deployment/payments-go-live.md`.
3. **Inspect Order & Payment Records by Gateway Reference**:
   ```bash
   php artisan tinker --execute="
     \$p = App\Models\Orders\Payment::where('gateway_reference', 'REF...')->with('order', 'transactions')->first();
     dump(\$p?->toArray());
   "
   ```

## 3. Mitigation Steps

### A. Run Manual Payment Reconciliation
If customers closed the browser before returning from an external gateway:
```bash
php artisan payments:reconcile --minutes=1
```
Reconciliation queries the upstream gateway API, marks valid active orders `paid`, or sets `requires_refund = true` when settlement succeeded after expiration.

### B. Review Payments Flagged for Refund (`requires_refund`)
```bash
php artisan tinker --execute="
  \$refunds = App\Models\Orders\Payment::where('requires_refund', true)->where('status', 'successful')->get(['id', 'order_id', 'amount', 'gateway_reference']);
  dump(\$refunds);
"
```
Process pending reimbursements via the Refund Ledger in `/admin/refunds` (automated adapter or verified manual bank reference without recording card PAN/IBAN).
