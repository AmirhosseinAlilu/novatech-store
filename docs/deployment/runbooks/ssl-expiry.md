# Incident Runbook: SSL/TLS Certificate Expiry

## 1. Symptoms & Alerts
- Browsers show `Your connection is not private` (`NET::ERR_CERT_DATE_INVALID`).
- Monitoring warns that TLS certificate expires in fewer than 14 days.
- Renewal errors in `certbot.timer` logs.

## 2. Inspect Current Certificate Dates
```bash
certbot certificates
```
Or check the live TLS handshake via OpenSSL:
```bash
echo | openssl s_client -servername shop.example.com -connect shop.example.com:443 2>/dev/null | openssl x509 -noout -dates
```

## 3. Mitigation Steps

### A. Dry-Run Renewal Test
```bash
sudo certbot renew --dry-run
```

### B. Force Certificate Renewal
```bash
sudo certbot renew --force-renewal
```

### C. Resolve Port 80 Challenge or Nginx Reload Issues
1. Confirm firewall permits inbound port 80 for ACME HTTP-01 verification:
   ```bash
   sudo ufw status
   ```
2. Confirm Nginx exposes `.well-known/acme-challenge/`:
   ```nginx
   location /.well-known/acme-challenge/ {
       root /var/www/certbot;
   }
   ```
3. Validate syntax and reload Nginx:
   ```bash
   sudo nginx -t && sudo systemctl reload nginx
   ```
