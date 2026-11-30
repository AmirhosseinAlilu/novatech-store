# Shop — backend

Laravel 12 REST API for Shop, a Persian RTL e-commerce platform. See the [root README](../README.md) for the project as a whole.

**Current phase: 3 (authentication and authorization) is complete.**

## Stack

- PHP 8.2+
- Laravel 12
- MySQL 8, InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`
- Laravel Sanctum — SPA cookie authentication, with the auth surface built on top (Phase 3)
- Pest 3 for tests, Laravel Pint for formatting

## Setup

Start MySQL in Laragon first. **Laragon's MySQL on this machine listens on port 3307** — `3306` belongs to an unrelated standalone MySQL service.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

The database `shop` must exist before `migrate`:

```sql
CREATE DATABASE `shop` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`.env` is never committed. `.env.example` carries placeholders only — never put real credentials in it, and never invent production values.

## Layout

| Path | Holds |
|------|-------|
| `app/Actions/` | One write use case per class (`RegisterUser`, `LoginUser`, `PlaceOrder`) |
| `app/Enums/` | PHP backed enums for closed sets (`UserRole`) |
| `app/Exceptions/` | `ApiExceptionRenderer` — the API error contract |
| `app/Http/Controllers/` | Thin; orchestrate one HTTP use case |
| `app/Http/Requests/` | Form Requests (validation + coarse authorization) |
| `app/Http/Resources/` | API Resources; the only place that decides which attributes are public |
| `app/Models/` | Persistence and relationships |
| `app/Policies/` | Per-model authorization |
| `app/Providers/` | `AppServiceProvider` defines the rate limiters and the password-reset link |
| `app/Services/` | Shared domain logic used by more than one Action (still empty) |
| `app/Support/` | `ApiResponse` — the one place the envelope is built |
| `routes/api.php` | Registered under `/api`; declares the `v1` group itself |

`app/Services/` is empty and holds only a `.gitkeep` — no domain logic is shared by two Actions yet. Do not create empty classes to fill a directory.

`bootstrap/app.php` is the Laravel 12 bootstrap. There is no `app/Http/Kernel.php` and no `RouteServiceProvider` — routing, middleware, and exception handling are configured there.

## API

Base path `/api/v1`. Every response uses one envelope:

```json
{ "success": true,  "data": {}, "meta": {}, "errors": [] }
{ "success": false, "data": null, "meta": {}, "errors": [ { "code": "…", "message": "…", "field": null } ] }
```

Build responses with `App\Support\ApiResponse`, not `response()->json()`. Full contract: [`docs/api/overview.md`](../docs/api/overview.md).

Implemented: `GET /api/v1/health` and the seven `/api/v1/auth` endpoints (register, login, forgot-password, reset-password, logout, me, password change). Nothing else.

```bash
php artisan route:list --path=api/v1   # the surface, from the running app
```

## Authentication

Session cookies for a first-party SPA, not bearer tokens. Two things are easy to get wrong:

- **The Origin header is what makes a request stateful.** Sanctum only applies the session and CSRF middleware when the request's `Origin`/`Referer` matches `SANCTUM_STATEFUL_DOMAINS`. A request without one has no session, and the endpoints that start one answer `400 BAD_REQUEST` instead of failing obscurely.
- **`FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS` describe the same deployment** and must be kept in step. There is no wildcard CORS, and you must never pair one with credentialed requests.

Roles are a single `role` column (`customer` / `admin` / `support`) backed by `App\Enums\UserRole`. Gate a route with the `role` alias — `['auth:sanctum', 'role:admin']` or `['auth:sanctum', 'role:admin,support']`. `role` is not fillable, no endpoint changes it, and React route guards are UX only. See [`docs/decisions/ADR-010-role-model.md`](../docs/decisions/ADR-010-role-model.md).

Local mail is `MAIL_MAILER=log`: a password-reset link is written to `storage/logs/laravel.log`, not delivered. That is expected, and the link is still correct — the test suite asserts its contents through the `array` transport.

## Testing

```bash
php artisan test
vendor/bin/pint --test
```

Tests run against a dedicated `shop_testing` MySQL schema configured in `phpunit.xml` — not SQLite, and not the development database. `tests/TestCase.php` aborts if the connection is anything other than `mysql`/`shop_testing`, so a misconfigured `.env` cannot wipe development data.

Run **one test process at a time**: each process `migrate:fresh`es that schema on its first database test, so two concurrent runs destroy each other's tables and fail in confusing ways. Use `php artisan test --parallel` if you want concurrency — it gives each process its own schema.

`RefreshDatabase` is opt-in per test file, not global:

```php
uses(RefreshDatabase::class);
```

`tests/TestCase.php` carries helpers for the auth suite — `spa()`, `forgetGuards()`, `customer()`, `signIn()`, `requestResetToken()`. Read the docblocks before using them: `spa()` is required on any auth request, and `forgetGuards()` is what stops a cached guard from answering `200` for a user who is actually signed out (which makes a test pass without proving anything). Both traps are explained in [`docs/architecture/backend.md`](../docs/architecture/backend.md).

## Conventions

Read [`docs/architecture/backend.md`](../docs/architecture/backend.md) before adding code. The short version:

- Controllers stay thin; business rules live in Actions and Services.
- Anything that leaves the API goes through an API Resource.
- A write touching more than one table runs in `DB::transaction()` inside the Action. No HTTP calls, mail, or queue dispatch inside a transaction.
- Never disable CSRF, auth middleware, or validation for convenience.
- Money is an integer count of rials. Timestamps are UTC and Gregorian.

## Useful commands

```bash
php artisan route:list          # confirm the API surface
php artisan migrate:status      # what has run
php artisan about               # environment summary
php artisan optimize:clear      # after changing config or routes
```
