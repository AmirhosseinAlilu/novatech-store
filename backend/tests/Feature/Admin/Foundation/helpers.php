<?php

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;

/**
 * Create a staff user holding exactly the given permission names.
 * Role defaults to `support` — the bundles live in the pivot, not the role.
 * Admin passes every check without any pivot rows at all.
 */
function staffWith(array $permissions = [], bool $acting = true): User
{
    $user = User::factory()->support()->create(['is_active' => true]);
    if ($permissions !== []) {
        $ids = collect($permissions)
            ->map(fn (string $name) => Permission::firstOrCreate(['name' => $name])->id)
            ->all();
        $user->permissions()->sync($ids);
    }
    if ($acting) {
        test()->actingAs($user, 'web');
    }
    return $user;
}

function staffAdmin(bool $acting = true): User
{
    $user = User::factory()->admin()->create(['is_active' => true]);
    if ($acting) {
        test()->actingAs($user, 'web');
    }
    return $user;
}
