<?php

namespace App\Enums;

/**
 * Where a product sits in its publication lifecycle.
 *
 * Persisted as a string in `products.status`, never as a native MySQL ENUM, so
 * a new state is a code change rather than a migration — the same rule
 * `UserRole` follows (see docs/architecture/backend.md).
 *
 * `draft` and `archived` are both invisible on the storefront, but they are not
 * the same state: a draft has never been published and is still being written,
 * while an archived product was published, may still be referenced by
 * historical orders, and is deliberately withdrawn. Collapsing them into one
 * boolean `is_active` would lose that distinction.
 */
enum ProductStatus: string
{
    /** Work in progress. Never served by a public catalog endpoint. */
    case Draft = 'draft';

    /** Published. The only state the storefront may read. */
    case Active = 'active';

    /** Withdrawn but retained. Hidden from the storefront, kept for history. */
    case Archived = 'archived';
}
