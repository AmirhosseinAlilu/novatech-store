<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (CSP)
    |--------------------------------------------------------------------------
    |
    | CSP mode can be 'report-only' (default for safe deployment) or 'enforce'.
    | Violations are posted to the report_uri which records them to the
    | security channel.
    |
    */
    'csp' => [
        'mode' => env('SECURITY_CSP_MODE', 'report-only'),
        'report_uri' => env('SECURITY_CSP_REPORT_URI', '/api/v1/csp-report'),
        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'https:'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Strict Transport Security (HSTS)
    |--------------------------------------------------------------------------
    |
    | Enforced on HTTPS responses when enabled. Defaults to true in production.
    |
    */
    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS_ENABLED', env('APP_ENV') === 'production'),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000), // 1 year
        'subdomains' => (bool) env('SECURITY_HSTS_SUBDOMAINS', false),
        'preload' => (bool) env('SECURITY_HSTS_PRELOAD', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Force HTTPS Redirect
    |--------------------------------------------------------------------------
    |
    | When enabled, plain HTTP requests are 301-redirected to HTTPS.
    |
    */
    'force_https' => (bool) env('FORCE_HTTPS', false),

];
