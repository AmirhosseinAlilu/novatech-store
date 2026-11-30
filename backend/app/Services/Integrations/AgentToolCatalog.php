<?php

namespace App\Services\Integrations;

final class AgentToolCatalog
{
    /**
     * Complete definitions of all available agent tools.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'search_products' => [
                'name' => 'search_products',
                'description' => 'Search active store products by name, slug, or category with bounded pagination.',
                'scope' => 'catalog:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/products/search',
                'parameters' => [
                    'type' => 'object',
                    'required' => ['query'],
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'minLength' => 2,
                            'maxLength' => 60,
                            'description' => 'Search query term',
                        ],
                        'category_id' => [
                            'type' => 'integer',
                            'description' => 'Optional category ID filter',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => 25,
                            'default' => 10,
                            'description' => 'Number of results per page (max 25)',
                        ],
                    ],
                ],
            ],
            'get_product' => [
                'name' => 'get_product',
                'description' => 'Retrieve full product details including variants, attributes, and stock status.',
                'scope' => 'catalog:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/products/{id_or_slug}',
                'parameters' => [
                    'type' => 'object',
                    'required' => ['id_or_slug'],
                    'properties' => [
                        'id_or_slug' => [
                            'type' => 'string',
                            'description' => 'Numeric product ID or slug',
                        ],
                    ],
                ],
            ],
            'list_categories' => [
                'name' => 'list_categories',
                'description' => 'List active catalog categories along with parent info and product counts.',
                'scope' => 'catalog:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/categories',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'parent_id' => [
                            'type' => 'integer',
                            'description' => 'Optional parent category ID to filter child categories',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'maximum' => 50,
                            'default' => 50,
                        ],
                    ],
                ],
            ],
            'lookup_order' => [
                'name' => 'lookup_order',
                'description' => 'Look up order status with two-factor verification (order number plus last 4 phone digits or email).',
                'scope' => 'orders:lookup',
                'method' => 'POST',
                'endpoint' => '/api/v1/agent/orders/lookup',
                'parameters' => [
                    'type' => 'object',
                    'required' => ['order_number'],
                    'properties' => [
                        'order_number' => [
                            'type' => 'string',
                            'description' => 'Order number (e.g. ORD-123456)',
                        ],
                        'phone_last4' => [
                            'type' => 'string',
                            'pattern' => '^[0-9]{4}$',
                            'description' => 'Last 4 digits of the customer or recipient phone number',
                        ],
                        'email' => [
                            'type' => 'string',
                            'format' => 'email',
                            'description' => 'Email address registered on the order or customer account',
                        ],
                    ],
                ],
            ],
            'low_stock' => [
                'name' => 'low_stock',
                'description' => 'List product variants with inventory stock at or below the specified threshold.',
                'scope' => 'inventory:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/inventory/low-stock',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'threshold' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => 50,
                            'default' => 5,
                            'description' => 'Low-stock warning threshold (default 5)',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'maximum' => 25,
                            'default' => 10,
                        ],
                    ],
                ],
            ],
            'daily_report' => [
                'name' => 'daily_report',
                'description' => 'Aggregated sales and order report for a given day (contains no customer PII).',
                'scope' => 'reports:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/reports/daily',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => [
                            'type' => 'string',
                            'format' => 'date',
                            'description' => 'Date in YYYY-MM-DD format (default: today)',
                        ],
                    ],
                ],
            ],
            'pending_reviews' => [
                'name' => 'pending_reviews',
                'description' => 'List customer reviews awaiting admin moderation with sanitized text wrapped in an untrusted envelope.',
                'scope' => 'reviews:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/reviews/pending',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => [
                            'type' => 'integer',
                            'maximum' => 25,
                            'default' => 10,
                        ],
                    ],
                ],
            ],
            'unanswered_questions' => [
                'name' => 'unanswered_questions',
                'description' => 'List unanswered customer questions with question text wrapped in an untrusted envelope.',
                'scope' => 'reviews:read',
                'method' => 'GET',
                'endpoint' => '/api/v1/agent/questions/unanswered',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => [
                            'type' => 'integer',
                            'maximum' => 25,
                            'default' => 10,
                        ],
                    ],
                ],
            ],
            'drafts' => [
                'name' => 'drafts',
                'description' => 'Create a draft reply or triage suggestion for human review in the admin panel. Never published automatically.',
                'scope' => 'drafts:write',
                'method' => 'POST',
                'endpoint' => '/api/v1/agent/drafts',
                'parameters' => [
                    'type' => 'object',
                    'required' => ['type', 'target_type', 'target_id', 'content'],
                    'properties' => [
                        'type' => [
                            'type' => 'string',
                            'enum' => ['answer', 'review_triage', 'product_faq', 'order_note'],
                        ],
                        'target_type' => [
                            'type' => 'string',
                            'enum' => ['question', 'review', 'product', 'order'],
                        ],
                        'target_id' => [
                            'type' => 'integer',
                        ],
                        'content' => [
                            'type' => 'object',
                            'description' => 'Suggested draft payload (e.g. text or action keys)',
                        ],
                        'confidence' => [
                            'type' => 'number',
                            'minimum' => 0.0,
                            'maximum' => 1.0,
                        ],
                        'reasoning' => [
                            'type' => 'string',
                            'maxLength' => 1000,
                        ],
                    ],
                ],
            ],
            'add_order_note' => [
                'name' => 'add_order_note',
                'description' => 'Add an internal staff-only note to an order attributed to the API client identity.',
                'scope' => 'notes:write',
                'method' => 'POST',
                'endpoint' => '/api/v1/agent/orders/{order}/notes',
                'parameters' => [
                    'type' => 'object',
                    'required' => ['note'],
                    'properties' => [
                        'note' => [
                            'type' => 'string',
                            'minLength' => 1,
                            'maxLength' => 1000,
                            'description' => 'Internal note text (max 1000 characters)',
                        ],
                    ],
                ],
            ],
        ];
    }
}
