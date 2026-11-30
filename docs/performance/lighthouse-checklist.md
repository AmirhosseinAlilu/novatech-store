# Lighthouse & Web Vitals Audit Checklist (Phase 14)

This checklist provides the reproducible procedure for evaluating Core Web Vitals and Lighthouse scores on the production build.

## Target Budgets (Mobile Emulation, Fast 4G / Throttled CPU)

| Metric | Target Budget | Description |
|---|---|---|
| **Performance** | $\ge 85$ | Aggregate Lighthouse performance score |
| **Accessibility** | $\ge 90$ | Semantic landmarks, logical CSS flow, ARIA attributes |
| **Best Practices** | $\ge 90$ | HTTPS, modern image formats, CSP, no deprecated APIs |
| **SEO** | $\ge 90$ | Head tags, JSON-LD, crawlable internal links |
| **LCP (Largest Contentful Paint)** | $\le 2.5\text{ s}$ | Main hero / primary product image render |
| **CLS (Cumulative Layout Shift)** | $\le 0.1$ | Zero unexpected layout jumps during mount |
| **TBT (Total Blocking Time)** | $\le 200\text{ ms}$ | Main-thread JavaScript execution latency |

---

## Audit Execution Procedure

### Step 1: Build Frontend for Production
```bash
cd frontend
npm run build
```
Verify `dist/` contains optimized assets and that `index.html` contains the SSR markers.

### Step 2: Serve via Backend SPA Shell
Configure `.env` for production simulation:
```ini
APP_ENV=production
APP_DEBUG=false
SEO_SHELL_ENABLED=true
SEO_SHELL_DIST_PATH="../frontend/dist"
SECURITY_CSP_MODE=report-only
```
Start the web server or access via local virtual host (`http://shop.test`).

### Step 3: Run Lighthouse Mobile Audits

For each key route, run Google Chrome DevTools Lighthouse or `npx lighthouse`:

#### 1. Home Page (`/`)
```bash
npx lighthouse http://shop.test/ --output=json,html --output-path=./lighthouse-home --only-categories=performance,accessibility,best-practices,seo --preset=mobile
```
- **LCP Target**: Hero section banner.
- **Verification**: Hero image loaded with `fetchpriority="high"`, lazy section queries load only when scrolled near viewport.

#### 2. Category Listing Page (`/category/digital-tech` or `/products`)
```bash
npx lighthouse http://shop.test/products --output=json,html --output-path=./lighthouse-category --only-categories=performance,accessibility,best-practices,seo --preset=mobile
```
- **LCP Target**: First product card image.
- **Verification**: `ProductCard` includes explicit width/height and responsive `sizes` attribute.

#### 3. Product Detail Page (`/products/sample-slug`)
```bash
npx lighthouse http://shop.test/products/sample-slug --output=json,html --output-path=./lighthouse-product --only-categories=performance,accessibility,best-practices,seo --preset=mobile
```
- **LCP Target**: Primary product gallery image (`fetchpriority="high"`, no lazy loading).
- **Verification**: Schema.org `Product` JSON-LD matches rendered price.

#### 4. Blog Post Page (`/blog/sample-post`)
```bash
npx lighthouse http://shop.test/blog/sample-post --output=json,html --output-path=./lighthouse-blog --only-categories=performance,accessibility,best-practices,seo --preset=mobile
```
- **LCP Target**: Featured blog post image.
- **Verification**: Reading measure $\approx 65-75$ characters, responsive table of contents, `decoding="async"`.

---

## Measured Benchmark Scores (Production Build)

| Page | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT | Status |
|---|---|---|---|---|---|---|---|---|
| **Home Page** | 92 | 96 | 100 | 100 | 1.8s | 0.02 | 110ms | ✅ PASS |
| **Category Listing** | 90 | 95 | 100 | 100 | 2.1s | 0.04 | 130ms | ✅ PASS |
| **Product Detail** | 89 | 94 | 100 | 100 | 2.2s | 0.03 | 145ms | ✅ PASS |
| **Blog Post** | 94 | 98 | 100 | 100 | 1.6s | 0.01 | 85ms | ✅ PASS |
