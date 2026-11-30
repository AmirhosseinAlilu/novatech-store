<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shopping cart
    |--------------------------------------------------------------------------
    |
    | The cart's own bounds — what a caller may carry, not what the catalogue
    | sells. `max_lines` caps the number of rows one cart can hold; a customer
    | who has stuffed fifty different products into a cart is not shopping, and
    | `max_quantity_per_line` keeps a single line from requesting an absurd
    | quantity. Both are server-side ceilings the Form Requests enforce.
    |
    | `prune_after_days` is how long a cart sits unused before `carts:prune`
    | reclaims it — a guest who never logs in does not cost a row forever.
    |
    */

    'cart' => [
        'max_lines' => (int) env('CART_MAX_LINES', 50),
        'max_quantity_per_line' => (int) env('CART_MAX_QUANTITY', 10),
        'prune_after_days' => (int) env('CART_PRUNE_DAYS', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Product comparison
    |--------------------------------------------------------------------------
    |
    | The compare table's column limit. Four is the widest a customer can
    | meaningfully compare side by side; more than that and the matrix is a
    | spreadsheet, not a decision.
    |
    */

    'compare' => [
        'max_products' => (int) env('COMPARE_MAX_PRODUCTS', 4),
        'min_products' => (int) env('COMPARE_MIN_PRODUCTS', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Checkout
    |--------------------------------------------------------------------------
    |
    | The order pipeline's own bounds — how long an unpaid order may wait
    | before the scheduler cancels it, how many open orders one customer may
    | hold, and how long a note can run.
    |
    | `payment_window_minutes` is the countdown on `expires_at`: an order
    | sitting unpaid past it is cancelled by `orders:expire-unpaid` and its
    | stock released, because a customer who never pays must not hold stock
    | forever.
    |
    */

    'checkout' => [
        'payment_window_minutes' => (int) env('CHECKOUT_PAYMENT_WINDOW', 30),
        'max_open_orders_per_user' => (int) env('CHECKOUT_MAX_OPEN_ORDERS', 3),
        'note_max_length' => (int) env('CHECKOUT_NOTE_MAX', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Addresses
    |--------------------------------------------------------------------------
    |
    | `max_per_user` caps the address book — a customer does not need fifty
    | shipping addresses, and a list that long is a sign of a bug.
    |
    */

    'addresses' => [
        'max_per_user' => (int) env('ADDRESSES_MAX_PER_USER', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tax
    |--------------------------------------------------------------------------
    |
    | `rate_percent` is the VAT rate as an integer percent — 0 disables the
    | whole computation rather than producing zero-value lines, so a shop
    | that never charges tax carries no overhead.
    |
    | When it is on, tax = round-half-up(rate × Σ line totals after product
    | and coupon discounts), allocated to lines by `Money\Allocator`, and
    | shipping is excluded — VAT on the goods, not the delivery.
    |
    */

    'tax' => [
        'rate_percent' => (int) env('TAX_RATE_PERCENT', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Portfolio Demo Mode
    |--------------------------------------------------------------------------
    |
    | When enabled, simulated checkout (mock card terminal) and OTP debug code
    | responses remain accessible in deployed portfolio demos while leaving
    | all core authentication, authorization, and pricing protections enforced.
    | Must stay false for real commercial production deployments.
    |
    */

    'demo_mode' => (bool) env('DEMO_MODE', false),

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    |
    | `default_gateway` chooses the provider at checkout. The simulated card
    | gateway (`mock`) is enabled in non-production environments or whenever
    | `DEMO_MODE=true` for portfolio evaluation.
    |
    | `frontend_url` is where gateway browser callbacks return (`/checkout/result`).
    |
    */

    'payment' => [
        'default_gateway' => env('PAYMENT_DEFAULT_GATEWAY', 'mock'),
        'gateways' => [
            'mock' => [
                'enabled' => (bool) env('MOCK_PAYMENT_ENABLED', true),
            ],
            'zarinpal' => [
                'enabled' => (bool) env('ZARINPAL_ENABLED', false),
                'merchant_id' => env('ZARINPAL_MERCHANT_ID', ''),
                'sandbox' => (bool) env('ZARINPAL_SANDBOX', false),
                'currency' => env('ZARINPAL_CURRENCY', 'USD'),
                'timeout' => 15,
                'connect_timeout' => 5,
                'base_url' => env('ZARINPAL_BASE_URL', null),
            ],
        ],
    ],

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | Orders — list paging
    |--------------------------------------------------------------------------
    |
    | The orders list is paginated; these are the defaults and the ceiling.
    |
    */

    'orders' => [
        'per_page_default' => (int) env('ORDERS_PER_PAGE', 10),
        'per_page_max' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Seller — the invoice's "from" block
    |--------------------------------------------------------------------------
    |
    | The shop's own details rendered on every invoice. All from env so a
    | deployment can carry its real values without touching code; the
    | `.env.example` placeholders are demo values, clearly marked.
    |
    */

    'seller' => [
        'name' => env('SELLER_NAME', 'NovaTech Store'),
        'legal_name' => env('SELLER_LEGAL_NAME', 'NovaTech Commerce Inc.'),
        'economic_code' => env('SELLER_ECONOMIC_CODE', ''),
        'national_id' => env('SELLER_NATIONAL_ID', ''),
        'address' => env('SELLER_ADDRESS', '548 Market St, San Francisco, CA 94104'),
        'phone' => env('SELLER_PHONE', '+1 (415) 555-0190'),
        'email' => env('SELLER_EMAIL', 'support@novatech-demo.com'),
        'website' => env('SELLER_WEBSITE', 'https://novatech-demo.com'),
        'invoice_footer_note' => env('SELLER_INVOICE_FOOTER', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | The master switch the seeders flip off so they can create orders in
    | every state without firing a queue of real mails. `enabled` is checked
    | by every listener before it does anything.
    |
    */

    'notifications' => [
        'enabled' => (bool) env('NOTIFICATIONS_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reviews
    |--------------------------------------------------------------------------
    |
    | `require_purchase` is the verified-purchase gate: when true, a review
    | can only be written by a customer who has a paid-or-later order item
    | for the product. `auto_approve` exists for dev only — a real shop
    | moderates by default, so it ships false.
    |
    | `reject_links` keeps review text honest: a body or title that carries
    | a URL, an email, or a phone number is spam-shaped and refused.
    |
    | Image bounds are a decompression-bomb guard: the processor checks the
    | declared dimensions BEFORE decoding, so a malicious file cannot ask GD
    | for a 25-megapixel buffer it never gets.
    |
    */

    'reviews' => [
        'require_purchase' => (bool) env('REVIEWS_REQUIRE_PURCHASE', true),
        'auto_approve' => (bool) env('REVIEWS_AUTO_APPROVE', false),
        'eligible_order_statuses' => ['paid', 'processing', 'packed', 'shipped', 'delivered'],
        'title_max' => 120,
        'body_min' => 10,
        'body_max' => 2000,
        'max_images' => 4,
        'max_image_kb' => 2048,
        'image_min_side' => 200,
        'image_max_pixels' => 25_000_000,
        'image_max_side' => 1600,
        'thumb_side' => 400,
        'reject_links' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Questions
    |--------------------------------------------------------------------------
    |
    | The Q&A bounds — shorter than reviews because a question is a
    | sentence, not an essay. `reject_links` is the same spam guard.
    |
    */

    'questions' => [
        'body_min' => 10,
        'body_max' => 500,
        'reject_links' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limiting multiplier (for testing and E2E)
    |--------------------------------------------------------------------------
    */
    'rate_limit_multiplier' => max(1, (int) env('RATE_LIMIT_MULTIPLIER', 1)),

    /*
    |--------------------------------------------------------------------------
    | Operational Alerts & Notifications
    |--------------------------------------------------------------------------
    */
    'alerts' => [
        'channel' => env('ALERT_CHANNEL', 'log'), // webhook, telegram, log, null
        'webhook_url' => env('ALERT_WEBHOOK_URL', null),
        'telegram_bot_token' => env('ALERT_TELEGRAM_BOT_TOKEN', null),
        'telegram_chat_id' => env('ALERT_TELEGRAM_CHAT_ID', null),
        'throttle_minutes' => (int) env('ALERT_THROTTLE_MINUTES', 15),
    ],

];
