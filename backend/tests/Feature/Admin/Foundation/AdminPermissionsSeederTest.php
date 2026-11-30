<?php

use App\Models\Permission;
use Database\Seeders\AdminPermissionsSeeder;
use Database\Seeders\DemoStaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds every permission name exactly once, and re-seeding is a no-op', function (): void {
    $this->seed(AdminPermissionsSeeder::class);
    $this->seed(AdminPermissionsSeeder::class);

    $names = \App\Support\Admin\AdminPermissions::ALL;
    expect(Permission::count())->toBe(count($names));
    foreach ($names as $name) {
        expect(Permission::where('name', $name)->exists())->toBeTrue("{$name} missing");
    }
});

it('creates one demo account per bundle with matching permissions, dev only', function (): void {
    $this->seed(AdminPermissionsSeeder::class);
    $this->seed(DemoStaffSeeder::class);
    $this->seed(DemoStaffSeeder::class); // idempotent

    $manager = \App\Models\User::where('email', 'manager@demo.test')->sole();
    $expected = \App\Support\Admin\AdminPermissions::rolePermissions('manager');
    expect($manager->permissions()->pluck('name')->sort()->values()->all())
        ->toBe(collect($expected)->sort()->values()->all());
    expect($manager->role->value)->toBe('support');

    $admin = \App\Models\User::where('email', 'admin@demo.test')->sole();
    expect($admin->role->value)->toBe('admin');
    expect($admin->permissions()->count())->toBe(0); // bypass carries it
});

it('refuses to seed demo staff in production', function (): void {
    // `db:seed` itself prompts in production before any seeder code runs, so
    // we test the seeder's own `isProduction()` guard directly.
    app()['env'] = 'production';

    // The dictionary seeder must still run in production — it's data, not
    // credentials. Only the demo *accounts* are gated.
    (new AdminPermissionsSeeder)->run();
    (new DemoStaffSeeder)->run();

    expect(\App\Models\User::where('email', 'LIKE', '%@demo.test')->count())->toBe(0);
    expect(Permission::where('name', 'dashboard.view')->exists())->toBeTrue();
});
