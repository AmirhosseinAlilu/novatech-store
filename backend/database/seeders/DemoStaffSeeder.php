<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use App\Support\Admin\AdminPermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The five demo staff accounts — one per permission bundle, for manual
 * verification of the admin panel.
 *
 * REFUSES to run in production: these are known, documented credentials
 * and shipping them would be a standing invitation. The demo data doc
 * (docs/deployment or README) lists the passwords.
 *
 * Accounts are `support`-roled with pivot permissions matching their bundle.
 * The admin demo gets `role=admin` instead — it exercises the bypass.
 * Idempotent: `updateOrCreate` on email, `sync` on the pivot.
 */
final class DemoStaffSeeder extends Seeder
{
    /** The documented demo credentials — deliberately simple, dev only. */
    public const PASSWORD = 'password';

    /**
     * slug => email. All share the same demo password.
     *
     * @var array<string, string>
     */
    private const ACCOUNTS = [
        'admin' => 'admin@demo.test',
        'manager' => 'manager@demo.test',
        'product_manager' => 'product-manager@demo.test',
        'order_manager' => 'order-manager@demo.test',
        'content_manager' => 'content-manager@demo.test',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            if ($this->command !== null) {
                $this->command->warn('DemoStaffSeeder refuses to run in production — these are known demo credentials.');
            }
            return;
        }

        foreach (self::ACCOUNTS as $slug => $email) {
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => AdminPermissions::roles()[$slug]['label'],
                    'password' => Hash::make(self::PASSWORD),
                    'role' => $slug === 'admin' ? UserRole::Admin : UserRole::Support,
                    'email_verified_at' => now(),
                    'is_active' => true,
                ],
            );

            if ($slug === 'admin') {
                // The admin's power is the role bypass — the pivot stays
                // empty so a permission revoking bug would actually show.
                continue;
            }

            $permissionIds = Permission::whereIn('name', AdminPermissions::rolePermissions($slug))
                ->pluck('id')
                ->all();
            $user->permissions()->sync($permissionIds);
        }
    }
}
