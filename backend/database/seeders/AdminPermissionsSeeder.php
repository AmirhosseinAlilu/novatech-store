<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Support\Admin\AdminPermissions;
use Illuminate\Database\Seeder;

/**
 * The Phase 12 permission dictionary — every capability the admin surface
 * knows, seeded once and safe to re-run (`firstOrCreate` never duplicates).
 *
 * This seeder only writes the dictionary. Who holds what is either the
 * admin role's implicit bypass or the demo-staff accounts created by
 * `DemoStaffSeeder` — real users' permission rows are never touched here.
 */
final class AdminPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Seeding the dictionary in production is fine — it's just rows.
        // Only *demo staff accounts* are gated.
        foreach (AdminPermissions::ALL as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
    }
}
