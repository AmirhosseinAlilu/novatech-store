<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Integrations Kill Switch
    |--------------------------------------------------------------------------
    |
    | Global kill switch for external automation and AI agent integrations.
    | When false, all agent tool routes return 503 and outbound webhook
    | deliveries are suppressed. In production, this defaults to false.
    |
    */

    'enabled' => (bool) env('INTEGRATIONS_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Agent Tool Constraints
    |--------------------------------------------------------------------------
    |
    | Hard boundaries for read-mostly AI agent responses. Response payloads
    | exceeding `max_response_bytes` are safely truncated to prevent context
    | flooding, and collections are capped at `max_list`.
    |
    */

    'agent' => [
        'max_response_bytes' => (int) env('AGENT_MAX_RESPONSE_BYTES', 8192),
        'max_list' => (int) env('AGENT_MAX_LIST', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound Webhooks Configuration
    |--------------------------------------------------------------------------
    |
    | Outbox delivery parameters, SSRF safety guards, and retry thresholds.
    | Private IP/loopback destinations are forbidden unless explicitly listed
    | in `allowed_private_hosts` during local testing or E2E suites.
    |
    */

    'webhooks' => [
        'allowed_private_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEBHOOKS_ALLOWED_PRIVATE_HOSTS', ''))))),
        'timeout' => (int) env('WEBHOOKS_TIMEOUT', 5),
        'max_attempts' => (int) env('WEBHOOKS_MAX_ATTEMPTS', 6),
        'disable_after_consecutive_failures' => (int) env('WEBHOOKS_DISABLE_AFTER_CONSECUTIVE_FAILURES', 20),
    ],

];
