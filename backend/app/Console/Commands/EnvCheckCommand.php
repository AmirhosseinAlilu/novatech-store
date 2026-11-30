<?php

namespace App\Console\Commands;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class EnvCheckCommand extends Command
{
    protected $signature = 'env:check 
        {--env-file= : Path to .env file to inspect} 
        {--strict : Fail on any warning} 
        {--check-paths : Verify referenced storage and dist paths exist}';

    protected $description = 'Validate environment variables and configuration for production readiness';

    protected array $errors = [];
    protected array $warnings = [];
    protected array $passes = [];

    public function handle(): int
    {
        $this->info('Starting Production Environment Check...');

        $envFile = $this->option('env-file');
        $env = [];

        if ($envFile) {
            if (! File::exists($envFile)) {
                $this->error("Specified env file does not exist: {$envFile}");
                return Command::FAILURE;
            }
            $env = Dotenv::parse(File::get($envFile));
        } else {
            // Read from current runtime environment & config
            $env = [
                'APP_ENV' => config('app.env'),
                'APP_DEBUG' => config('app.debug') ? 'true' : 'false',
                'APP_KEY' => config('app.key'),
                'APP_URL' => config('app.url'),
                'FRONTEND_URL' => config('shop.frontend_url', config('app.frontend_url')),
                'APP_TIMEZONE' => config('app.timezone'),
                'LOG_LEVEL' => config('logging.channels.daily.level', 'debug'),
                'DB_HOST' => config('database.connections.mysql.host'),
                'DB_DATABASE' => config('database.connections.mysql.database'),
                'DB_USERNAME' => config('database.connections.mysql.username'),
                'DB_PASSWORD' => config('database.connections.mysql.password'),
                'QUEUE_CONNECTION' => config('queue.default'),
                'CACHE_STORE' => config('cache.default'),
                'SESSION_SECURE_COOKIE' => config('session.secure') ? 'true' : 'false',
                'SESSION_SAME_SITE' => config('session.same_site'),
                'SANCTUM_STATEFUL_DOMAINS' => is_array(config('sanctum.stateful')) ? implode(',', config('sanctum.stateful')) : config('sanctum.stateful'),
                'CORS_ALLOWED_ORIGINS' => is_array(config('cors.allowed_origins')) ? implode(',', config('cors.allowed_origins')) : config('cors.allowed_origins'),
                'TRUSTED_PROXIES' => getenv('TRUSTED_PROXIES') ?: null,
                'MAIL_MAILER' => config('mail.default'),
                'MAIL_FROM_ADDRESS' => config('mail.from.address'),
                'MOCK_PAYMENT_ENABLED' => config('shop.payment.gateways.mock.enabled') ? 'true' : 'false',
                'PAYMENT_DEFAULT_GATEWAY' => config('shop.payment.default_gateway'),
                'ZARINPAL_MERCHANT_ID' => config('shop.payment.gateways.zarinpal.merchant_id'),
                'ZARINPAL_SANDBOX' => config('shop.payment.gateways.zarinpal.sandbox') ? 'true' : 'false',
                'DEMO_MODE' => config('shop.demo_mode') ? 'true' : 'false',
                'SEO_INDEXING_ENABLED' => config('shop.seo.indexing_enabled') ? 'true' : 'false',
                'SEO_SHELL_ENABLED' => config('shop.seo.shell_enabled') ? 'true' : 'false',
                'CSP_REPORT_ONLY' => config('security.csp_report_only') ? 'true' : 'false',
                'NOTIFICATIONS_ENABLED' => config('shop.notifications.enabled') ? 'true' : 'false',
                'ALERT_WEBHOOK_URL' => getenv('ALERT_WEBHOOK_URL') ?: null,
                'INTEGRATIONS_ENABLED' => config('integrations.enabled') ? 'true' : 'false',
                'SMS_ENABLED' => config('messaging.sms.enabled') ? 'true' : 'false',
                'SMS_DRIVER' => config('messaging.sms.driver'),
                'OTP_STORE_PLAINTEXT' => config('messaging.otp.store_plaintext') ? 'true' : 'false',
                'MESSAGING_HASH_KEY' => config('messaging.hash_key'),
                'KAVENEGAR_API_KEY' => config('messaging.kavenegar.api_key'),
                'KAVENEGAR_SENDER' => config('messaging.kavenegar.sender'),
                'RETURNS_ENABLED' => config('returns.enabled') ? 'true' : 'false',
                'RETURNS_WINDOW_DAYS' => (string) config('returns.window_days', 7),
                'SEARCH_ENGINE' => config('search.engine'),
                'MEILI_HOST' => config('search.meili.host'),
                'MEILI_SEARCH_KEY' => config('search.meili.search_key'),
                'MEILI_ADMIN_KEY' => config('search.meili.admin_key'),
                'MEILI_INDEX_PREFIX' => config('search.meili.index_prefix'),
                'MEILI_MASTER_KEY' => getenv('MEILI_MASTER_KEY') ?: null,
            ];
        }

        $this->runValidations($env);

        if ($this->option('check-paths')) {
            $this->validatePaths();
        }

        $this->printReport();

        if (count($this->errors) > 0) {
            $this->error("\n❌ Environment check FAILED with " . count($this->errors) . ' error(s).');
            return Command::FAILURE;
        }

        if ($this->option('strict') && count($this->warnings) > 0) {
            $this->error("\n❌ Strict mode: check FAILED due to " . count($this->warnings) . ' warning(s).');
            return Command::FAILURE;
        }

        $this->info("\n✅ All environment checks passed successfully.");
        return Command::SUCCESS;
    }

    protected function runValidations(array $env): void
    {
        $get = fn (string $key, $default = null) => $env[$key] ?? $default;
        $isProd = ($get('APP_ENV') === 'production');

        // APP_ENV
        $appEnv = $get('APP_ENV');
        if ($appEnv !== 'production') {
            $this->errors['APP_ENV'] = "Must be 'production' (current: {$appEnv})";
        } else {
            $this->passes['APP_ENV'] = 'production';
        }

        // APP_DEBUG
        $appDebug = strtolower((string) $get('APP_DEBUG'));
        if ($appDebug === 'true' || $appDebug === '1') {
            $this->errors['APP_DEBUG'] = 'Must be disabled in production';
        } else {
            $this->passes['APP_DEBUG'] = 'false';
        }

        // APP_KEY
        $appKey = (string) $get('APP_KEY');
        if (! str_starts_with($appKey, 'base64:')) {
            $this->errors['APP_KEY'] = 'Must start with base64:';
        } else {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded === false || strlen($decoded) < 32) {
                $this->errors['APP_KEY'] = 'Key length must be at least 32 bytes';
            } else {
                $this->passes['APP_KEY'] = 'Valid base64 key';
            }
        }

        // APP_URL & FRONTEND_URL
        $appUrl = (string) $get('APP_URL');
        $frontendUrl = (string) $get('FRONTEND_URL');

        if (! str_starts_with($appUrl, 'https://')) {
            $this->errors['APP_URL'] = "Must start with https:// (current: {$appUrl})";
        } else {
            $this->passes['APP_URL'] = $appUrl;
        }

        if (! str_starts_with($frontendUrl, 'https://')) {
            $this->errors['FRONTEND_URL'] = "Must start with https:// (current: {$frontendUrl})";
        } else {
            $this->passes['FRONTEND_URL'] = $frontendUrl;
        }

        if ($appUrl && $frontendUrl) {
            $appHost = parse_url($appUrl, PHP_URL_HOST);
            $feHost = parse_url($frontendUrl, PHP_URL_HOST);
            if ($appHost && $feHost && $appHost !== $feHost) {
                $this->warnings['ORIGIN_ALIGNMENT'] = "APP_URL host ({$appHost}) differs from FRONTEND_URL host ({$feHost}). Monolith expects same-origin.";
            }
        }

        // APP_TIMEZONE
        $tz = (string) $get('APP_TIMEZONE');
        if ($tz !== 'UTC') {
            $this->errors['APP_TIMEZONE'] = "Must be UTC (current: {$tz})";
        } else {
            $this->passes['APP_TIMEZONE'] = 'UTC';
        }

        // LOG_LEVEL
        $logLevel = strtolower((string) $get('LOG_LEVEL', 'info'));
        if ($logLevel === 'debug') {
            $this->errors['LOG_LEVEL'] = 'Cannot be debug in production';
        } else {
            $this->passes['LOG_LEVEL'] = $logLevel;
        }

        // Database
        $dbHost = $get('DB_HOST');
        $dbName = $get('DB_DATABASE');
        $dbUser = $get('DB_USERNAME');
        $dbPass = (string) $get('DB_PASSWORD');

        if (empty($dbHost) || empty($dbName)) {
            $this->errors['DB_CONFIG'] = 'DB_HOST and DB_DATABASE must be configured';
        }
        if (strtolower((string) $dbUser) === 'root') {
            $this->errors['DB_USERNAME'] = "Cannot run as 'root' in production; use dedicated app user";
        } elseif (empty($dbUser)) {
            $this->errors['DB_USERNAME'] = 'DB_USERNAME cannot be empty';
        } else {
            $this->passes['DB_USERNAME'] = $dbUser;
        }

        if (strlen($dbPass) < 16) {
            $this->errors['DB_PASSWORD'] = 'Production database password must be at least 16 characters';
        } else {
            $this->passes['DB_PASSWORD'] = 'Strong (≥16 chars)';
        }

        // Queue
        $queue = strtolower((string) $get('QUEUE_CONNECTION'));
        if ($queue === 'sync' || empty($queue)) {
            $this->errors['QUEUE_CONNECTION'] = 'Cannot use sync queue in production';
        } else {
            $this->passes['QUEUE_CONNECTION'] = $queue;
        }

        // Cache
        $cache = strtolower((string) $get('CACHE_STORE', $get('CACHE_DRIVER')));
        if (in_array($cache, ['array', 'null', ''], true)) {
            $this->errors['CACHE_STORE'] = "Cannot use array/null cache in production (current: {$cache})";
        } else {
            $this->passes['CACHE_STORE'] = $cache;
        }

        // Session
        $sessionSecure = strtolower((string) $get('SESSION_SECURE_COOKIE'));
        if ($sessionSecure !== 'true' && $sessionSecure !== '1') {
            $this->errors['SESSION_SECURE_COOKIE'] = 'Must be true in production';
        } else {
            $this->passes['SESSION_SECURE_COOKIE'] = 'true';
        }

        $sameSite = strtolower((string) $get('SESSION_SAME_SITE', 'lax'));
        if (! in_array($sameSite, ['lax', 'strict'], true)) {
            $this->errors['SESSION_SAME_SITE'] = "Must be 'lax' or 'strict' (current: {$sameSite})";
        } else {
            $this->passes['SESSION_SAME_SITE'] = $sameSite;
        }

        // Sanctum & CORS
        $rawDomains = $get('SANCTUM_STATEFUL_DOMAINS');
        $sanctumDomains = is_array($rawDomains) ? implode(',', $rawDomains) : (string) $rawDomains;
        if (str_contains($sanctumDomains, 'localhost') || str_contains($sanctumDomains, '127.0.0.1')) {
            $this->errors['SANCTUM_STATEFUL_DOMAINS'] = 'Cannot contain localhost or 127.0.0.1 in production';
        } elseif (empty($sanctumDomains)) {
            $this->errors['SANCTUM_STATEFUL_DOMAINS'] = 'Must configure production domain';
        } else {
            $this->passes['SANCTUM_STATEFUL_DOMAINS'] = $sanctumDomains;
        }

        $cors = (string) $get('CORS_ALLOWED_ORIGINS');
        if (str_contains($cors, '*')) {
            $this->errors['CORS_ALLOWED_ORIGINS'] = 'Wildcard (*) origins are forbidden in production';
        } elseif (! empty($cors) && ! str_starts_with($cors, 'https://')) {
            $this->errors['CORS_ALLOWED_ORIGINS'] = 'Origins must be https://';
        } else {
            $this->passes['CORS_ALLOWED_ORIGINS'] = $cors ?: 'Default (None)';
        }

        // Trusted Proxies
        $proxies = (string) $get('TRUSTED_PROXIES');
        if (empty($proxies)) {
            $this->warnings['TRUSTED_PROXIES'] = 'TRUSTED_PROXIES is not set; recommended behind reverse proxy';
        } elseif ($proxies === '*') {
            $this->warnings['TRUSTED_PROXIES'] = "TRUSTED_PROXIES is set to '*' wildcard";
        } else {
            $this->passes['TRUSTED_PROXIES'] = $proxies;
        }

        // Mail
        $mailer = strtolower((string) $get('MAIL_MAILER'));
        if (in_array($mailer, ['log', 'array', ''], true)) {
            $this->errors['MAIL_MAILER'] = "Cannot use log or array mailer in production (current: {$mailer})";
        } else {
            $this->passes['MAIL_MAILER'] = $mailer;
        }

        $from = (string) $get('MAIL_FROM_ADDRESS');
        if (! filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $this->errors['MAIL_FROM_ADDRESS'] = "Invalid email format: {$from}";
        } else {
            $this->passes['MAIL_FROM_ADDRESS'] = $from;
        }

        // Payments
        $demoMode = filter_var($get('DEMO_MODE', 'false'), FILTER_VALIDATE_BOOLEAN);
        $mockEnabled = strtolower((string) $get('MOCK_PAYMENT_ENABLED'));
        if ($mockEnabled === 'true' || $mockEnabled === '1') {
            if ($demoMode) {
                $this->passes['MOCK_PAYMENT_ENABLED'] = 'true (Demo Mode enabled)';
            } else {
                $this->errors['MOCK_PAYMENT_ENABLED'] = 'Mock payment gateway must be disabled in production';
            }
        } else {
            $this->passes['MOCK_PAYMENT_ENABLED'] = 'false';
        }

        $defaultGw = strtolower((string) $get('PAYMENT_DEFAULT_GATEWAY', $demoMode ? 'mock' : 'zarinpal'));
        if ($defaultGw === 'mock') {
            if ($demoMode) {
                $this->passes['PAYMENT_DEFAULT_GATEWAY'] = 'mock (Demo Mode enabled)';
            } else {
                $this->errors['PAYMENT_DEFAULT_GATEWAY'] = 'Cannot set mock as default payment gateway';
            }
        } else {
            $this->passes['PAYMENT_DEFAULT_GATEWAY'] = $defaultGw;
        }

        if ($defaultGw === 'zarinpal') {
            $merchantId = (string) $get('ZARINPAL_MERCHANT_ID');
            $sandbox = strtolower((string) $get('ZARINPAL_SANDBOX'));
            if (empty($merchantId)) {
                $this->errors['ZARINPAL_MERCHANT_ID'] = 'ZarinPal merchant ID is required when default';
            } elseif ($merchantId === '00000000-0000-0000-0000-000000000000') {
                $this->errors['ZARINPAL_MERCHANT_ID'] = 'Cannot use placeholder UUID merchant ID in production';
            } else {
                $this->passes['ZARINPAL_MERCHANT_ID'] = 'Configured';
            }

            if ($sandbox === 'true' || $sandbox === '1') {
                $this->errors['ZARINPAL_SANDBOX'] = 'ZarinPal sandbox must be false in production';
            } else {
                $this->passes['ZARINPAL_SANDBOX'] = 'false';
            }
        }

        // SEO & Security Flags
        $seoIndex = $get('SEO_INDEXING_ENABLED');
        if ($seoIndex === null || $seoIndex === '') {
            $this->errors['SEO_INDEXING_ENABLED'] = 'Must be explicitly set to true or false';
        } else {
            $this->passes['SEO_INDEXING_ENABLED'] = $seoIndex;
        }

        $seoShell = $get('SEO_SHELL_ENABLED');
        if ($seoShell === null || $seoShell === '') {
            $this->errors['SEO_SHELL_ENABLED'] = 'Must be explicitly set to true or false';
        } else {
            $this->passes['SEO_SHELL_ENABLED'] = $seoShell;
        }

        $cspReportOnly = strtolower((string) $get('CSP_REPORT_ONLY'));
        if ($cspReportOnly === 'true' || $cspReportOnly === '1') {
            $this->warnings['CSP_REPORT_ONLY'] = 'CSP is in report-only mode; switch to enforcement once verified';
        } else {
            $this->passes['CSP_REPORT_ONLY'] = 'Enforced';
        }

        $notifEnabled = strtolower((string) $get('NOTIFICATIONS_ENABLED'));
        if ($notifEnabled !== 'true' && $notifEnabled !== '1') {
            $this->errors['NOTIFICATIONS_ENABLED'] = 'Notifications must be enabled in production';
        } else {
            $this->passes['NOTIFICATIONS_ENABLED'] = 'true';
        }

        // Alert Webhook
        $alertHook = (string) $get('ALERT_WEBHOOK_URL', $get('ALERT_TELEGRAM_BOT_TOKEN'));
        if (empty($alertHook)) {
            $this->warnings['ALERTING'] = 'No ALERT_WEBHOOK_URL or Telegram alerting configured';
        } else {
            $this->passes['ALERTING'] = 'Configured';
        }

        // Integrations & AI Agent Layer
        $integrationsEnabled = strtolower((string) $get('INTEGRATIONS_ENABLED', 'true'));
        $this->passes['INTEGRATIONS_ENABLED'] = $integrationsEnabled;

        // Messaging & SMS
        $smsEnabled = filter_var($get('SMS_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
        if ($smsEnabled) {
            $smsDriver = strtolower((string) $get('SMS_DRIVER', $get('SMS_PROVIDER', 'log')));
            if (in_array($smsDriver, ['log', 'null'], true)) {
                $this->errors['SMS_DRIVER'] = "Cannot use '{$smsDriver}' SMS driver in production when SMS is enabled";
            } else {
                $this->passes['SMS_DRIVER'] = $smsDriver;
            }

            if ($smsDriver === 'kavenegar') {
                $kavKey = (string) $get('KAVENEGAR_API_KEY');
                $kavSender = (string) $get('KAVENEGAR_SENDER');
                if (empty($kavKey)) {
                    $this->errors['KAVENEGAR_API_KEY'] = 'KAVENEGAR_API_KEY is required when using kavenegar driver';
                }
                if (empty($kavSender)) {
                    $this->errors['KAVENEGAR_SENDER'] = 'KAVENEGAR_SENDER is required when using kavenegar driver';
                }
            }
        } else {
            $this->passes['SMS_ENABLED'] = 'Disabled (optional)';
        }

        $otpStorePlaintext = strtolower((string) $get('OTP_STORE_PLAINTEXT', 'false'));
        if ($otpStorePlaintext === 'true' || $otpStorePlaintext === '1') {
            $this->errors['OTP_STORE_PLAINTEXT'] = 'Storing plaintext OTP codes is strictly forbidden in production';
        } else {
            $this->passes['OTP_STORE_PLAINTEXT'] = 'false';
        }

        $hashKey = (string) $get('MESSAGING_HASH_KEY', $get('APP_KEY'));
        if (empty($hashKey) || strlen($hashKey) < 32) {
            $this->errors['MESSAGING_HASH_KEY'] = 'MESSAGING_HASH_KEY (or APP_KEY) is required and must be at least 32 characters in production';
        } else {
            $this->passes['MESSAGING_HASH_KEY'] = 'Configured';
        }

        // Returns & Refunds Configuration
        $returnsEnabled = filter_var($get('RETURNS_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN);
        $this->passes['RETURNS_ENABLED'] = $returnsEnabled ? 'true' : 'false';

        $windowDays = (int) $get('RETURNS_WINDOW_DAYS', 7);
        if ($windowDays < 1 || $windowDays > 90) {
            $this->warnings['RETURNS_WINDOW_DAYS'] = "RETURNS_WINDOW_DAYS should be between 1 and 90 days (currently {$windowDays})";
        } else {
            $this->passes['RETURNS_WINDOW_DAYS'] = (string) $windowDays;
        }

        // Search Configuration (Phase 20)
        $searchEngine = $get('SEARCH_ENGINE', 'database');
        $this->passes['SEARCH_ENGINE'] = $searchEngine;

        if ($searchEngine === 'meilisearch') {
            $meiliHost = $get('MEILI_HOST', 'http://127.0.0.1:7700');
            $parsedHost = parse_url($meiliHost, PHP_URL_HOST);
            $parsedScheme = parse_url($meiliHost, PHP_URL_SCHEME);

            $isLocal = in_array($parsedHost, ['127.0.0.1', 'localhost', '::1'], true);
            $isPrivate = filter_var($parsedHost, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

            if (! $isLocal && ! $isPrivate && $parsedScheme === 'http') {
                $this->errors['MEILI_HOST'] = "Public Meilisearch host must use https://, got: {$meiliHost}";
            } else {
                $this->passes['MEILI_HOST'] = $meiliHost;
            }

            // MEILI_MASTER_KEY must NOT be in runtime env
            if (! empty($get('MEILI_MASTER_KEY'))) {
                $this->errors['MEILI_MASTER_KEY'] = 'MEILI_MASTER_KEY must NOT be present in runtime environment.';
            } else {
                $this->passes['MEILI_MASTER_KEY'] = 'Absent (Secure)';
            }

            // Keys validation
            $searchKey = $get('MEILI_SEARCH_KEY');
            $adminKey = $get('MEILI_ADMIN_KEY');

            if (empty($searchKey) || strlen($searchKey) < 32) {
                $this->errors['MEILI_SEARCH_KEY'] = 'MEILI_SEARCH_KEY is required and must be at least 32 characters in length.';
            } else {
                $this->passes['MEILI_SEARCH_KEY'] = 'Configured';
            }

            if (empty($adminKey) || strlen($adminKey) < 32) {
                $this->errors['MEILI_ADMIN_KEY'] = 'MEILI_ADMIN_KEY is required and must be at least 32 characters in length.';
            } else {
                $this->passes['MEILI_ADMIN_KEY'] = 'Configured';
            }

            if (! empty($searchKey) && ! empty($adminKey) && $searchKey === $adminKey) {
                $this->errors['MEILI_KEY_ISOLATION'] = 'MEILI_SEARCH_KEY and MEILI_ADMIN_KEY must not be identical.';
            }

            $prefix = $get('MEILI_INDEX_PREFIX', 'shop');
            if ($isProd && $prefix === 'shop') {
                $this->warnings['MEILI_INDEX_PREFIX'] = "Default index prefix 'shop' used in production. Recommended to specify unique project prefix.";
            } else {
                $this->passes['MEILI_INDEX_PREFIX'] = $prefix;
            }
        }

        // Placeholders check across all values
        $exactPlaceholders = ['changeme', 'secret', 'password', 'admin', 'root', 'xxxx', 'null', 'undefined', '00000000-0000-0000-0000-000000000000'];
        $domainPlaceholders = ['example.com', 'sample.example', 'your-domain.com'];

        foreach ($env as $k => $v) {
            $strVal = is_array($v) ? implode(',', $v) : (string) $v;
            $strVal = strtolower(trim($strVal));
            if ($strVal === '') continue;

            if (in_array($strVal, $exactPlaceholders, true)) {
                $this->errors["PLACEHOLDER_{$k}"] = "Value matches insecure placeholder '{$strVal}'";
            }

            foreach ($domainPlaceholders as $dph) {
                if (str_contains($strVal, $dph)) {
                    $this->errors["PLACEHOLDER_{$k}"] = "Value contains dummy domain '{$dph}'";
                }
            }
        }
    }

    protected function validatePaths(): void
    {
        $storage = storage_path();
        if (! File::isDirectory($storage) || ! is_writable($storage)) {
            $this->errors['PATH_STORAGE'] = "Storage directory is not writable: {$storage}";
        } else {
            $this->passes['PATH_STORAGE'] = 'Writable';
        }

        $logs = storage_path('logs');
        if (! File::isDirectory($logs) || ! is_writable($logs)) {
            $this->errors['PATH_LOGS'] = "Logs directory is not writable: {$logs}";
        } else {
            $this->passes['PATH_LOGS'] = 'Writable';
        }
    }

    protected function printReport(): void
    {
        $rows = [];
        foreach ($this->passes as $k => $v) {
            $rows[] = ['PASS', $k, $v];
        }
        foreach ($this->warnings as $k => $v) {
            $rows[] = ['WARN', $k, $v];
        }
        foreach ($this->errors as $k => $v) {
            $rows[] = ['FAIL', $k, $v];
        }

        $this->table(['Result', 'Variable / Check', 'Details'], $rows);
    }
}
