<?php

namespace App\Support\Admin;

/**
 * The admin permission dictionary and the role bundles built on it.
 *
 * Phase 12 keeps `users.role` as the three-value discriminator from Phase 3
 * (customer / admin / support — ADR-010). The spec's five staff roles are
 * permission bundles, not new role values: "Manager" is "a user who holds
 * every permission except these two", and the permission table already
 * expresses exactly that. Adding role values would split the same fact
 * across two columns.
 *
 * `role=admin` still bypasses every check (`User::hasPermission`), so the
 * Admin bundle is declared for documentation and `assignable` logic, and is
 * never literally synced onto anyone.
 */
final class AdminPermissions
{
    /**
     * Every permission name the admin surface knows.
     *
     * @var list<string>
     */
    public const ALL = [
        'dashboard.view',
        'products.view', 'products.create', 'products.update', 'products.delete', 'products.publish',
        'categories.manage',
        'brands.manage',
        'attributes.manage',
        'inventory.adjust',
        'discounts.manage',
        'coupons.manage',
        'orders.view', 'orders.update', 'orders.cancel', 'orders.refund',
        'shipments.manage',
        'payments.view',
        'shipping_methods.manage',
        'users.view', 'users.update', 'users.assign_roles',
        'reviews.moderate',
        'questions.moderate', 'questions.answer',
        'content.manage',
        'blog.manage',
        'comments.moderate',
        'seo.manage',
        'settings.manage',
        'integrations.manage',
        'drafts.review',
        'messaging.view',
        'messaging.manage',
        'returns.view',
        'returns.process',
        'returns.refund',
        'refunds.view',
        'search.view',
        'search.manage',
        'search.reindex',
        'audit.view',
    ];

    /**
     * The named staff bundles, keyed by slug.
     *
     * `admin` is a pseudo-bundle — admins hold permissions through the role
     * bypass, not the pivot — listed here so /admin/roles can show the full
     * picture and the escalation rules can compare bundles.
     *
     * @return array<string, array{label: string, permissions: list<string>, pseudo?: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => [
                'label' => 'System Administrator',
                'permissions' => self::ALL,
                'pseudo' => true,
            ],
            'manager' => [
                'label' => 'Senior Manager',
                'permissions' => array_values(array_diff(self::ALL, [
                    'users.assign_roles', 'settings.manage', 'integrations.manage', 'messaging.manage',
                ])),
            ],
            'product_manager' => [
                'label' => 'Product Manager',
                'permissions' => [
                    'dashboard.view',
                    'products.view', 'products.create', 'products.update', 'products.delete', 'products.publish',
                    'categories.manage', 'brands.manage', 'attributes.manage',
                    'inventory.adjust', 'discounts.manage',
                    'questions.answer',
                    'search.view', 'search.manage',
                ],
            ],
            'order_manager' => [
                'label' => 'Order Manager',
                'permissions' => [
                    'dashboard.view',
                    'orders.view', 'orders.update', 'orders.cancel',
                    'shipments.manage', 'payments.view', 'users.view',
                    'returns.view', 'returns.process', 'refunds.view',
                ],
            ],
            'content_manager' => [
                'label' => 'Content Manager',
                'permissions' => [
                    'dashboard.view',
                    'content.manage',
                    'blog.manage',
                    'comments.moderate',
                    'seo.manage',
                    'reviews.moderate', 'questions.moderate', 'questions.answer',
                    'drafts.review',
                ],
            ],
        ];
    }

    /**
     * The permission names that make up a bundle, for display and diffing.
     *
     * @return list<string>
     */
    public static function rolePermissions(string $slug): array
    {
        return self::roles()[$slug]['permissions'] ?? [];
    }
}
