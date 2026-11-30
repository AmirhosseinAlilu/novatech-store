<?php

use App\Console\Commands\EnvCheckCommand;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->fixturesDir = storage_path('framework/testing/env_fixtures');
    File::ensureDirectoryExists($this->fixturesDir);
});

afterEach(function () {
    File::deleteDirectory($this->fixturesDir);
});

it('passes on a valid production env file', function () {
    $validEnv = <<<'ENV'
APP_NAME=Shop
APP_ENV=production
APP_KEY=base64:4v+eP5eT56eM74gU+3b4H9QZ+dF9qR3vY2qW1zX0mLo=
APP_DEBUG=false
APP_URL=https://shop.sample.ir
FRONTEND_URL=https://shop.sample.ir
APP_TIMEZONE=UTC
LOG_LEVEL=info
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=shop_prod
DB_USERNAME=shop_app
DB_PASSWORD=aVeryStrongPassword123!@#456
QUEUE_CONNECTION=database
CACHE_STORE=file
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=shop.sample.ir
CORS_ALLOWED_ORIGINS=https://shop.sample.ir
TRUSTED_PROXIES=127.0.0.1
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailprovider.ir
MAIL_PORT=587
MAIL_USERNAME=shop_mailer
MAIL_PASSWORD=MailSecret12345678!
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@shop.sample.ir
MAIL_FROM_NAME=Shop
MOCK_PAYMENT_ENABLED=false
PAYMENT_DEFAULT_GATEWAY=zarinpal
ZARINPAL_MERCHANT_ID=a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d
ZARINPAL_SANDBOX=false
SEO_INDEXING_ENABLED=true
SEO_SHELL_ENABLED=true
CSP_REPORT_ONLY=false
NOTIFICATIONS_ENABLED=true
ALERT_WEBHOOK_URL=https://hooks.sample.ir/alerts
ENV;

    $filePath = $this->fixturesDir . '/.env.valid';
    File::put($filePath, $validEnv);

    $this->artisan(EnvCheckCommand::class, ['--env-file' => $filePath, '--strict' => true])
        ->expectsOutputToContain('Environment Check')
        ->assertExitCode(0);
});

it('fails on production misconfigurations', function () {
    $badEnv = <<<'ENV'
APP_ENV=production
APP_DEBUG=true
DB_USERNAME=root
DB_PASSWORD=short
QUEUE_CONNECTION=sync
CACHE_STORE=array
SESSION_SECURE_COOKIE=false
SESSION_SAME_SITE=none
SANCTUM_STATEFUL_DOMAINS=localhost:5173
CORS_ALLOWED_ORIGINS=*
MAIL_MAILER=log
MOCK_PAYMENT_ENABLED=true
NOTIFICATIONS_ENABLED=false
ENV;

    $filePath = $this->fixturesDir . '/.env.bad';
    File::put($filePath, $badEnv);

    $this->artisan(EnvCheckCommand::class, ['--env-file' => $filePath])
        ->assertExitCode(1);
});

it('promotes warnings to failure under --strict', function () {
    $warnEnv = <<<'ENV'
APP_ENV=production
APP_KEY=base64:4v+eP5eT56eM74gU+3b4H9QZ+dF9qR3vY2qW1zX0mLo=
APP_DEBUG=false
APP_URL=https://shop.sample.ir
FRONTEND_URL=https://shop.sample.ir
APP_TIMEZONE=UTC
LOG_LEVEL=info
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=shop_prod
DB_USERNAME=shop_app
DB_PASSWORD=aVeryStrongPassword123!@#456
QUEUE_CONNECTION=database
CACHE_STORE=file
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=shop.sample.ir
CORS_ALLOWED_ORIGINS=https://shop.sample.ir
TRUSTED_PROXIES=*
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailprovider.ir
MAIL_PORT=587
MAIL_USERNAME=shop_mailer
MAIL_PASSWORD=MailSecret12345678!
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@shop.sample.ir
MAIL_FROM_NAME=Shop
MOCK_PAYMENT_ENABLED=false
PAYMENT_DEFAULT_GATEWAY=zarinpal
ZARINPAL_MERCHANT_ID=a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d
ZARINPAL_SANDBOX=false
SEO_INDEXING_ENABLED=true
SEO_SHELL_ENABLED=true
CSP_REPORT_ONLY=true
NOTIFICATIONS_ENABLED=true
ENV;

    $filePath = $this->fixturesDir . '/.env.warn';
    File::put($filePath, $warnEnv);

    // Non-strict: warnings pass (exit code 0)
    $this->artisan(EnvCheckCommand::class, ['--env-file' => $filePath])
        ->assertExitCode(0);

    // Strict: warnings fail (exit code 1)
    $this->artisan(EnvCheckCommand::class, ['--env-file' => $filePath, '--strict' => true])
        ->assertExitCode(1);
});

it('rejects placeholder values like example.com or all-zero UUIDs', function () {
    $placeholderEnv = <<<'ENV'
APP_ENV=production
APP_KEY=base64:4v+eP5eT56eM74gU+3b4H9QZ+dF9qR3vY2qW1zX0mLo=
APP_URL=https://shop.example.com
DB_PASSWORD=secret
ZARINPAL_MERCHANT_ID=00000000-0000-0000-0000-000000000000
ENV;

    $filePath = $this->fixturesDir . '/.env.placeholder';
    File::put($filePath, $placeholderEnv);

    $this->artisan(EnvCheckCommand::class, ['--env-file' => $filePath])
        ->assertExitCode(1);
});

it('verifies paths when --check-paths is enabled', function () {
    $this->artisan(EnvCheckCommand::class, ['--check-paths' => true])
        ->assertExitCode(1); // Fails because current dev environment is local, not production
});

it('permits mock payment gateway in production when DEMO_MODE is true', function () {
    $demoEnv = <<<'ENV'
APP_NAME="NovaTech Store"
APP_ENV=production
APP_KEY=base64:4v+eP5eT56eM74gU+3b4H9QZ+dF9qR3vY2qW1zX0mLo=
APP_DEBUG=false
APP_URL=https://novatech-demo.com
FRONTEND_URL=https://novatech-demo.com
APP_TIMEZONE=UTC
LOG_LEVEL=info
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=shop_prod
DB_USERNAME=shop_app
DB_PASSWORD=aVeryStrongPassword123!@#456
QUEUE_CONNECTION=database
CACHE_STORE=file
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=novatech-demo.com
CORS_ALLOWED_ORIGINS=https://novatech-demo.com
TRUSTED_PROXIES=127.0.0.1
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailprovider.com
MAIL_PORT=587
MAIL_USERNAME=shop_mailer
MAIL_PASSWORD=MailSecret12345678!
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@novatech-demo.com
MAIL_FROM_NAME="NovaTech Store"
DEMO_MODE=true
MOCK_PAYMENT_ENABLED=true
PAYMENT_DEFAULT_GATEWAY=mock
SEO_INDEXING_ENABLED=true
SEO_SHELL_ENABLED=true
CSP_REPORT_ONLY=false
NOTIFICATIONS_ENABLED=true
ALERT_WEBHOOK_URL=https://hooks.novatech-demo.com/alerts
ENV;

    $filePath = $this->fixturesDir . '/.env.demo';
    File::put($filePath, $demoEnv);

    $this->artisan(EnvCheckCommand::class, ['--env-file' => $filePath, '--strict' => true])
        ->assertExitCode(0);
});
