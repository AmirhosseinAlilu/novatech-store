<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SMS Core & Driver Configuration
    |--------------------------------------------------------------------------
    */
    'sms' => [
        'enabled' => env('SMS_ENABLED', true),
        'driver' => env('SMS_DRIVER', 'log'), // 'log', 'null', 'kavenegar'
        'daily_cap' => (int) env('SMS_DAILY_CAP', 5000),
        'marketing_daily_cap' => (int) env('SMS_MARKETING_DAILY_CAP', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP Security & Throttling
    |--------------------------------------------------------------------------
    */
    'otp' => [
        'ttl' => 120, // 2 minutes
        'max_attempts' => 5,
        'resend_cooldown' => 60, // 60 seconds
        'phone_rate_limit_hour' => 5,
        'phone_rate_limit_day' => 10,
        'ip_rate_limit_hour' => 20,
        'lockout_minutes' => 15,
        'global_daily_cap' => (int) env('OTP_GLOBAL_DAILY_CAP', 3000),
        'store_plaintext' => (bool) env('OTP_STORE_PLAINTEXT', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quiet Hours for Marketing Messages
    |--------------------------------------------------------------------------
    */
    'quiet_hours' => [
        'start' => '21:00',
        'end' => '09:00',
        'timezone' => env('MESSAGING_QUIET_HOURS_TZ', 'UTC'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Marketing Policies
    |--------------------------------------------------------------------------
    */
    'marketing' => [
        'frequency_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dedicated Messaging Hash Key (Decoupled from APP_KEY)
    |--------------------------------------------------------------------------
    */
    'hash_key' => env('MESSAGING_HASH_KEY', env('APP_KEY')),

    /*
    |--------------------------------------------------------------------------
    | Inbound Webhook Secret
    |--------------------------------------------------------------------------
    */
    'webhook_secret' => env('MESSAGING_WEBHOOK_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Kavenegar Gateway Settings
    |--------------------------------------------------------------------------
    */
    'kavenegar' => [
        'api_key' => env('KAVENEGAR_API_KEY'),
        'sender' => env('KAVENEGAR_SENDER', '10008663'),
        'templates' => [
            'auth_otp' => env('KAVENEGAR_TEMPLATE_OTP', 'verify-otp'),
            'order_paid' => env('KAVENEGAR_TEMPLATE_ORDER_PAID', 'order-paid'),
            'order_shipped' => env('KAVENEGAR_TEMPLATE_ORDER_SHIPPED', 'order-shipped'),
            'security_phone_changed' => env('KAVENEGAR_TEMPLATE_SECURITY', 'security-alert'),
            'abandoned_cart' => env('KAVENEGAR_TEMPLATE_ABANDONED_CART', 'abandoned-cart'),
            'stock_available' => env('KAVENEGAR_TEMPLATE_STOCK', 'stock-available'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Abandoned Cart Settings
    |--------------------------------------------------------------------------
    */
    'abandoned_cart' => [
        'window_min_hours' => 24,
        'window_max_hours' => 72,
    ],

    /*
    |--------------------------------------------------------------------------
    | Stock Alert Settings
    |--------------------------------------------------------------------------
    */
    'stock_alerts' => [
        'max_pending_per_user' => 20,
        'expire_days' => 90,
    ],
];
