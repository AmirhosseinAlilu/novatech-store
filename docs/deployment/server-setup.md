# Ubuntu 24.04 LTS Server Setup Guide

This document provides exact, reproducible steps for provisioning a production Linux host (Ubuntu 24.04 LTS VPS, ≥ 2 GB RAM) for the Shop monolith.

> [!IMPORTANT]
> **Hosting Location & Gateway Compatibility Notice**:
> When enabling optional regional payment or SMS gateway adapters in production (instead of the built-in Stripe/standard or mock drivers), verify whether outbound API requests from your hosting region are permitted by the gateway provider's firewall or allow-list policy.

---

## 1. Initial Access & Non-Root Operator Setup

Login as `root` via SSH:

```bash
ssh root@YOUR_SERVER_IP
```

Create a dedicated `deploy` system user with sudo privileges:

```bash
# Create deploy user with bash shell
adduser --gecos "" deploy
usermod -aG sudo deploy
usermod -aG www-data deploy

# Setup SSH key for deploy user
mkdir -p /home/deploy/.ssh
chmod 700 /home/deploy/.ssh
cat ~/.ssh/authorized_keys > /home/deploy/.ssh/authorized_keys
chown -R deploy:deploy /home/deploy/.ssh
chmod 600 /home/deploy/.ssh/authorized_keys
```

---

## 2. SSH & Firewall Hardening

Edit `/etc/ssh/sshd_config.d/99-hardened.conf`:

```bash
cat << 'EOF' | sudo tee /etc/ssh/sshd_config.d/99-hardened.conf
PermitRootLogin no
PasswordAuthentication no
PubkeyAuthentication yes
X11Forwarding no
MaxAuthTries 3
EOF

sudo systemctl restart ssh
```

Configure UFW firewall:

```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw limit 22/tcp comment 'SSH rate limited'
sudo ufw allow 80/tcp comment 'HTTP ACME'
sudo ufw allow 443/tcp comment 'HTTPS'
sudo ufw enable
```

---

## 3. System Swap & Auto Security Updates

Create a 2 GB swap file to prevent out-of-memory crashes on 2 GB VPS:

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

Enable automatic unattended security updates:

```bash
sudo apt update && sudo apt install -y unattended-upgrades
sudo dpkg-reconfigure --priority=low unattended-upgrades
```

---

## 4. Install Runtime Dependencies

Add Ondřej Surý's PHP repository (for canonical PHP 8.2+):

```bash
sudo apt install -y software-properties-common curl gnupg2 ca-certificates lsb-release
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
```

Install Nginx, MySQL 8, PHP 8.2 and all required extensions:

```bash
sudo apt install -y \
  nginx \
  mysql-server \
  php8.2-fpm \
  php8.2-cli \
  php8.2-bcmath \
  php8.2-curl \
  php8.2-gd \
  php8.2-intl \
  php8.2-mbstring \
  php8.2-mysql \
  php8.2-opcache \
  php8.2-xml \
  php8.2-zip \
  certbot \
  python3-certbot-nginx \
  rclone \
  fail2ban
```

---

## 5. MySQL Configuration & Least-Privilege Users

Apply MySQL production settings from repository:

```bash
sudo cp deploy/mysql/shop.cnf /etc/mysql/conf.d/shop.cnf
sudo systemctl restart mysql
```

Secure MySQL and create schemas/grants:

```bash
# Execute grants script with unique generated passwords
sudo mysql < deploy/mysql/grants.sql
```

---

## 6. Directory Layout & Permissions Architecture

Create the zero-downtime release directory structure:

```bash
sudo mkdir -p /var/www/shop/releases
sudo mkdir -p /var/www/shop/shared/storage/app/public
sudo mkdir -p /var/www/shop/shared/storage/framework/{cache,sessions,views}
sudo mkdir -p /var/www/shop/shared/storage/logs
sudo mkdir -p /var/www/certbot
sudo mkdir -p /var/log/php-fpm

# Ownership model: Code owned by deploy, shared storage writable by www-data
sudo chown -R deploy:www-data /var/www/shop
sudo chmod -R 755 /var/www/shop
sudo chmod -R 775 /var/www/shop/shared/storage
sudo chmod -R 775 /var/www/certbot
```

Create `/var/www/shop/shared/.env` using `backend/.env.production.example` as a template:

```bash
sudo cp backend/.env.production.example /var/www/shop/shared/.env
sudo chown deploy:www-data /var/www/shop/shared/.env
sudo chmod 640 /var/www/shop/shared/.env
```

---

## 7. Service Configurations Installation

### 7.1 PHP-FPM Configuration
```bash
sudo cp deploy/php/php.ini /etc/php/8.2/fpm/conf.d/99-shop.ini
sudo cp deploy/php/pool.d/shop.conf /etc/php/8.2/fpm/pool.d/shop.conf
sudo systemctl restart php8.2-fpm
```

### 7.2 Nginx Configuration
```bash
sudo cp deploy/nginx/conf.d/shop-limits.conf /etc/nginx/conf.d/shop-limits.conf
sudo cp deploy/nginx/shop.conf /etc/nginx/sites-available/shop.conf
sudo ln -sf /etc/nginx/sites-available/shop.conf /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

### 7.3 Systemd Workers, Cron & Logrotate
```bash
sudo cp deploy/systemd/shop-queue@.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable shop-queue@1.service shop-queue@2.service

sudo cp deploy/cron/shop /etc/cron.d/shop
sudo chmod 644 /etc/cron.d/shop

sudo cp deploy/logrotate/shop /etc/logrotate.d/shop
sudo chmod 644 /etc/logrotate.d/shop

sudo cp deploy/fail2ban/jail.d/shop.conf /etc/fail2ban/jail.d/shop.conf
sudo systemctl restart fail2ban
```

---

## 8. TLS Certificate Issuance (Certbot)

Run Certbot webroot mode once DNS A/AAAA records point to the server:

```bash
sudo certbot certonly --webroot -w /var/www/certbot \
  -d shop.example.com -d www.shop.example.com \
  --agree-tos --email admin@example.com --no-eff-email

# Test automated certificate renewal
sudo certbot renew --dry-run
```

---

## 9. Verification Checklist

- [ ] `ssh deploy@SERVER_IP` succeeds; `ssh root@SERVER_IP` fails (refused).
- [ ] `sudo ufw status` displays ports 22, 80, 443 active.
- [ ] `free -m` displays 2048 MB Swap available.
- [ ] `php -v` confirms PHP 8.2+ installed.
- [ ] `sudo mysql -u shop_app -p -e "SHOW DATABASES;"` shows `shop`.
- [ ] `curl -I http://shop.example.com` returns 301 redirect to HTTPS.
- [ ] `systemctl status php8.2-fpm` and `systemctl status nginx` are `active (running)`.
