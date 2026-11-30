<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Search Engine
    |--------------------------------------------------------------------------
    |
    | Supported: "database", "meilisearch"
    | Default is "database" which runs pure LIKE queries without external deps.
    |
    */

    'engine' => env('SEARCH_ENGINE', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Meilisearch Configuration
    |--------------------------------------------------------------------------
    */

    'meili' => [
        'host' => env('MEILI_HOST', 'http://127.0.0.1:7700'),
        'search_key' => env('MEILI_SEARCH_KEY'),
        'admin_key' => env('MEILI_ADMIN_KEY'),
        'master_key' => env('MEILI_MASTER_KEY'),
        'index_prefix' => env('MEILI_INDEX_PREFIX', 'shop'),

        'timeouts' => [
            'search' => (float) env('MEILI_TIMEOUT_SEARCH', 0.3),     // 300ms
            'connect' => (float) env('MEILI_TIMEOUT_CONNECT', 0.1),   // 100ms
            'admin' => (float) env('MEILI_TIMEOUT_ADMIN', 5.0),       // 5.0s
            'batch' => (float) env('MEILI_TIMEOUT_BATCH', 15.0),      // 15.0s
        ],

        'circuit' => [
            'failure_threshold' => (int) env('MEILI_CIRCUIT_FAILURES', 5),
            'failure_window' => (int) env('MEILI_CIRCUIT_WINDOW', 30), // seconds
            'reset_timeout' => (int) env('MEILI_CIRCUIT_RESET', 30),   // seconds
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Candidate Limit & Matching Strategy
    |--------------------------------------------------------------------------
    */

    'candidate_limit' => (int) env('SEARCH_CANDIDATE_LIMIT', 1000),
    'matching_strategy' => env('SEARCH_MATCHING_STRATEGY', 'last'), // 'last', 'all', 'frequency'

    /*
    |--------------------------------------------------------------------------
    | Suggestions Settings
    |--------------------------------------------------------------------------
    */

    'suggestions' => [
        'products_limit' => (int) env('SEARCH_SUGGEST_PRODUCTS', 5),
        'categories_limit' => (int) env('SEARCH_SUGGEST_CATEGORIES', 3),
        'brands_limit' => (int) env('SEARCH_SUGGEST_BRANDS', 3),
        'popular_limit' => (int) env('SEARCH_SUGGEST_POPULAR', 5),
        'cache_ttl' => (int) env('SEARCH_SUGGEST_TTL', 60), // seconds
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics & Housekeeping
    |--------------------------------------------------------------------------
    */

    'analytics' => [
        'retention_days' => (int) env('SEARCH_ANALYTICS_RETENTION_DAYS', 400),
    ],

    'outbox' => [
        'batch' => (int) env('SEARCH_OUTBOX_BATCH', 500),
        'lease_seconds' => (int) env('SEARCH_OUTBOX_LEASE_SECONDS', 120),
    ],

    'verify' => [
        'drift_alert_percent' => (float) env('SEARCH_DRIFT_ALERT_PERCENT', 1.0),
    ],

    'meilisearch_enabled' => (bool) env('SEARCH_MEILISEARCH_ENABLED', true),
];
