# Incident Runbook: Mail Delivery Failures

## 1. Symptoms & Alerts
- Customers not receiving order confirmations, invoices, or password reset links.
- Outbound emails routed to Spam / Junk folders.
- `Connection could not be established with host` or `Authentication failed` entries in `laravel.log`.

## 2. Triage & Diagnostics

1. **Run Masked SMTP Test**:
   ```bash
   php artisan mail:test admin@example.com
   ```
2. **Check Recent Mail Errors**:
   ```bash
   grep -i "mail:test" /var/www/shop/shared/storage/logs/laravel-*.log | tail -n 20
   ```
3. **Verify DNS & TCP Connectivity**:
   - Check SPF/TXT records:
     ```bash
     dig +short TXT shop.example.com
     ```
   - Test outbound SMTP port reachability:
     ```bash
     nc -zv smtp.example.com 587
     ```

## 3. Mitigation Steps

### A. Authentication Failed
- Confirm `MAIL_USERNAME` and `MAIL_PASSWORD` in `/var/www/shop/.env`.
- Refresh cached Laravel configuration:
  ```bash
  sudo -u www-data php /var/www/shop/current/artisan config:cache
  ```

### B. Connection Timeout on Port 587 / 465
- Inspect server firewall rules:
  ```bash
  sudo ufw status
  ```
- Some VPS providers block outbound SMTP ports by default; contact support or switch to an API-based SMTP relay port.

### C. Emails Landing in Spam
- Ensure valid DKIM signing keys are published in DNS.
- Enforce a valid DMARC record (`p=quarantine` or `p=reject`).
