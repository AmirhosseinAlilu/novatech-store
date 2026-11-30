<?php

return [
    'enabled' => env('RETURNS_ENABLED', true),
    'window_days' => (int) env('RETURNS_WINDOW_DAYS', 7),
    'max_open_per_user' => (int) env('RETURNS_MAX_OPEN_PER_USER', 3),
    'max_requests_per_order' => (int) env('RETURNS_MAX_REQUESTS_PER_ORDER', 3),
    'approved_expiry_days' => (int) env('RETURNS_APPROVED_EXPIRY_DAYS', 14),
    'draft_expiry_hours' => (int) env('RETURNS_DRAFT_EXPIRY_HOURS', 24),
    'max_evidence_images' => (int) env('RETURNS_MAX_EVIDENCE_IMAGES', 5),
    'max_deduction_percent' => (int) env('RETURNS_MAX_DEDUCTION_PERCENT', 50),
    'goodwill_max_percent' => (int) env('RETURNS_GOODWILL_MAX_PERCENT', 20),
    'refund_shipping_on_fault' => (bool) env('RETURNS_REFUND_SHIPPING_ON_FAULT', true),

    'high_return_rate' => [
        'lookback_days' => 180,
        'min_returns' => 3,
        'threshold_percent' => 40,
    ],

    'policy_text' => 'Returns are accepted within 7 days of delivery in accordance with store return terms. Items opened due to personal preference or change of mind are not eligible for return.',
];
