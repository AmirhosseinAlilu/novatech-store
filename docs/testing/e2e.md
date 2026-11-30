# End-to-End Testing (Playwright) Guide

## Environment Architecture

- **Backend (API Server)**: Runs on port `8001` via `php artisan serve --env=e2e --port=8001`.
- **Database**: Dedicated MySQL database `shop_e2e` (Laragon default credentials on port `3307`). Protected by strict environment and name guards (`APP_ENV=e2e` and `DB_DATABASE` matching `/_e2e$/`).
- **Frontend (SPA Preview)**: Serves `dist-e2e` on port `4173` via `npm run preview -- --port 4173`. Proxies `/api`, `/sanctum`, `/sitemap.xml`, and `/robots.txt` to the backend on `http://127.0.0.1:8001` so that the browser operates against a single unified origin.

## Windows & Laragon Specifics

- In the Laragon local environment, default Apache/Nginx web servers listen on ports 80/443, while MySQL 8.0 listens on port 3307.
- Playwright uses dedicated test ports `8001` (backend) and `4173` (frontend preview) to avoid colliding with any running Laragon Apache/Nginx instances.
- Ensure the MySQL service in Laragon is running prior to starting E2E test runs.

## Commands

```powershell
# 1. Reset and seed the E2E database
cd backend
php artisan e2e:reset --env=e2e

# 2. Build the frontend for E2E mode
cd ../frontend
npm run build:e2e

# 3. Run all E2E test journeys
npm run e2e

# 4. Interactive UI mode
npm run e2e:ui

# 5. View test report
npm run e2e:report
```

## Accessibility & Layout Policy

- Every critical journey runs automated axe-core verification (`a11y(page)`), enforcing WCAG 2.0 A/AA and WCAG 2.1 AA rules with zero serious or critical violations.
- Viewport assertions verify `html[dir="ltr"]` and ensure zero horizontal page scroll on both Desktop (1280x720) and Mobile (Pixel 5, 375x667).
