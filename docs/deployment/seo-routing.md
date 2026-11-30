# Web Server Deployment & SEO Routing Configuration

Date: October 2026  
Status: Production Guide  
Skills Applied: `rest-api-expert`

---

## 1. Overview

In production, the web server (Nginx, Caddy, or Apache) must route:
1. Static asset files (`/assets/*`, `.woff2`, `.css`, `.js`, `.webp`, `.png`) directly from disk with immutable caching headers.
2. SEO and crawler endpoints (`/sitemap.xml`, `/sitemaps/*`, `/robots.txt`, `/blog/feed.xml`) directly to Laravel's `index.php`.
3. REST API routes (`/api/v1/*`) to Laravel's `index.php`.
4. Storefront client routes (`/`, `/products/*`, `/category/*`, `/blog/*`) through Laravel's `SpaShellController` (via `index.php`) so that route-specific `<head>` tags and semantic `#root` snapshots are injected before reaching the browser or crawler.

---

## 2. Nginx Production Configuration

```nginx
server {
    listen 443 ssl http2;
    server_name example.com;

    root /var/www/shop/backend/public;
    index index.php;

    # Charset
    charset utf-8;

    # Security Headers
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # 1. Static built frontend assets (Immutable cache)
    location /assets/ {
        alias /var/www/shop/frontend/dist/assets/;
        expires 1y;
        add_header Cache-Control "public, max-age=31536000, immutable";
        access_log off;
        try_files $uri =404;
    }

    # 2. Public uploads / storage (WebP, product images)
    location /storage/ {
        alias /var/www/shop/backend/storage/app/public/;
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        access_log off;
        try_files $uri =404;
    }

    # 3. Dedicated robots and favicon
    location = /favicon.ico {
        access_log off;
        log_not_found off;
    }

    # 4. XML Sitemaps, Robots, and RSS Feeds (handled by Laravel)
    location ~* ^/(sitemap\.xml|sitemaps/.*\.xml|robots\.txt|blog/feed\.xml)$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        include fastcgi_params;
    }

    # 5. All other routes (API + SPA Shell fallback)
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # PHP-FPM Handler
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    # Deny access to hidden files (.env, .git)
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

---

## 3. Caddyfile Configuration

```caddyfile
example.com {
    root * /var/www/shop/backend/public
    encode gzip zstd

    # Static assets
    handle_path /assets/* {
        root * /var/www/shop/frontend/dist/assets
        header Cache-Control "public, max-age=31536000, immutable"
        file_server
    }

    # Public storage
    handle_path /storage/* {
        root * /var/www/shop/backend/storage/app/public
        header Cache-Control "public, max-age=2592000"
        file_server
    }

    # Sitemaps, Feed, API, and SPA Shell fallback
    handle {
        php_fastcgi unix//var/run/php/php8.2-fpm.sock
        file_server
    }
}
```

---

## 4. Verification & Smoke Test Checklist

After deploying the web server config, run:
```bash
# 1. Verify robots.txt returns text/plain and correct directives
curl -I https://example.com/robots.txt

# 2. Verify XML sitemap index returns text/xml
curl -I https://example.com/sitemap.xml

# 3. Verify RSS feed returns application/rss+xml
curl -I https://example.com/blog/feed.xml

# 4. Verify SPA shell returns 200 with data-seo-ssr attributes
curl -s https://example.com/blog | grep 'data-seo-ssr'

# 5. Verify slug redirect returns single-hop 301
curl -I https://example.com/products/old-slug
```
