<?php

namespace App\Enums;

/**
 * The closed set of roles a user may hold.
 *
 * Persisted in `users.role` as a string, never as a native MySQL ENUM column,
 * so adding a role later is a code change without a schema migration
 * (docs/architecture/backend.md).
 *
 * Phase 3 ships exactly these three. It deliberately ships no permission
 * tables: a full RBAC matrix is not needed by any endpoint yet, and
 * docs/architecture/security.md defers it. See docs/decisions/ADR-010.
 */
enum UserRole: string
{
    case Customer = 'customer';
    case Admin = 'admin';
    case Support = 'support';
}
