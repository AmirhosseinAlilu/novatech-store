# Payment Gateway & Transactional Mail Setup

This guide explains configuring payment gateways (simulated Demo/Portfolio gateway and live payment adapters) alongside production SMTP mail delivery for NovaTech Store.

---

## 1. Gateway Options

NovaTech Store supports pluggable payment adapters behind `PaymentGatewayInterface`:

- **`mock` (Default Portfolio / Demo Gateway)**: Renders the interactive checkout simulator at `/payment/mock/{reference}` so visitors can test approved payments, declined cards, and cancellations without real money. Allowed in non-local environments only when `DEMO_MODE=true`.
- **`zarinpal` (Optional Legacy Gateway Adapter)**: Supported for live integrations needing redirect-based authority tokens and verification.

---

## 2. Environment Variables

Configure `.env` (`/var/www/shop/.env`):

### Portfolio / Demo Mode
```env
DEMO_MODE=true
MOCK_PAYMENT_ENABLED=true
PAYMENT_DEFAULT_GATEWAY=mock
```

### Live Gateway Example (e.g., ZarinPal adapter)
```env
DEMO_MODE=false
MOCK_PAYMENT_ENABLED=false
PAYMENT_DEFAULT_GATEWAY=zarinpal

ZARINPAL_ENABLED=true
ZARINPAL_MERCHANT_ID=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
ZARINPAL_SANDBOX=false
ZARINPAL_CURRENCY=USD
```

> [!CAUTION]
> In non-demo production (`APP_ENV=production` and `DEMO_MODE=false`), `ZARINPAL_SANDBOX=true` or `MOCK_PAYMENT_ENABLED=true` is rejected by `php artisan env:check --strict`.

---

## 3. Automated Payment Reconciliation

If a shopper completes payment on an external gateway page and closes the tab before the browser redirects back to `/api/v1/payments/{gateway}/callback`, a scheduled reconciliation job runs every 5 minutes:

```bash
php artisan payments:reconcile --minutes=10
```

### Reconciliation Outcomes:
1. **Order still `awaiting_payment`**: Marks the order `paid`, finalizes stock reservation, and dispatches confirmation notifications.
2. **Order expired or cancelled**: Verifies settlement safely and flags `requires_refund = true` in the payment ledger so staff can process a manual or automated refund without silent data loss.

---

## 4. Production Transactional Mail (SMTP)

To send order confirmations, invoices, and password-reset emails:

1. **Configure `.env`**:
   ```env
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.mailgun.org
   MAIL_PORT=587
   MAIL_USERNAME=postmaster@shop.example.com
   MAIL_PASSWORD=your-secure-smtp-password
   MAIL_ENCRYPTION=tls
   MAIL_FROM_ADDRESS=noreply@shop.example.com
   MAIL_FROM_NAME="NovaTech Store"
   ```

2. **DNS Authentication Records**:
   - **SPF**: `v=spf1 include:... ~all`
   - **DKIM**: Public key record provided by your SMTP vendor
   - **DMARC**: `v=DMARC1; p=quarantine; rua=mailto:dmarc-reports@shop.example.com`

3. **Non-Leaking Mail Test**:
   ```bash
   php artisan mail:test admin@example.com
   ```
   Expected output:
   ```text
   Sending test email...
    - Mail driver: smtp
    - From: NovaTech Store <noreply@shop.example.com>
    - To: a***n@example.com
   Test email sent successfully in 214.35 ms.
   ```
