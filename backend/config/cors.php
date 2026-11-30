<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | The React SPA runs on its own origin during development (Vite) and on
    | the storefront domain in production, so the API must answer preflights
    | for those origins only.
    |
    | There is deliberately no "*" default:
    |   1. Sanctum authenticates with cookies, so `supports_credentials` is
    |      true. Browsers reject "Access-Control-Allow-Origin: *" together
    |      with credentials, and treat "Access-Control-Allow-Headers: *" as a
    |      literal header name in that mode — hence the explicit lists.
    |   2. Failing closed means an unset CORS_ALLOWED_ORIGINS blocks
    |      cross-origin calls instead of silently exposing the API.
    |
    | Set CORS_ALLOWED_ORIGINS in .env as a comma-separated list, e.g.
    |   CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'storage/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Accept-Language',
        'Authorization',
        'Content-Type',
        'Idempotency-Key',
        'Origin',
        'X-Requested-With',
        'X-XSRF-TOKEN',
        'X-CSRF-TOKEN',
        'X-Request-Id',
        'If-None-Match',
    ],

    /*
     * `Idempotent-Replayed` is the header the order endpoint sets on a
     * replayed response; without it here the SPA's fetch can see the
     * 200 but not the flag that says "this came from the first try."
     * `Retry-After` informs the client when rate limited (429).
     * `X-Request-Id` permits the SPA to log or surface incident tracking IDs.
     * `ETag` allows HTTP caching and 304 revalidation.
     */
    'exposed_headers' => [
        'Idempotent-Replayed',
        'Retry-After',
        'X-Request-Id',
        'ETag',
    ],

    'max_age' => 600,

    'supports_credentials' => true,

];
