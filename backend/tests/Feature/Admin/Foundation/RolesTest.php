<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\AdminPermissionsSeeder;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(AdminPermissionsSeeder::class));

it('marks every bundle assignable for an admin', function (): void {
    staffAdmin();
    $roles = collect($this->getJson('/api/v1/admin/roles')->json('data'));
    expect($roles)->not->toBeEmpty();
    expect($roles->every(fn ($r) => $r['assignable'] === true))->toBeTrue();
    expect($roles->firstWhere('slug', 'admin')['is_role'])->toBeTrue();
});

it('marks a bundle unassignable when the actor lacks even one of its permissions', function (): void {
    // An order manager holds the order_manager bundle — they can read /roles
    // but have no assign_rights power, so even the bundles they do not
    // satisfy must report assignable=true in the listing (the UI disables
    // the *action*, not the read).
    staffWith(\App\Support\Admin\AdminPermissions::rolePermissions('order_manager'));
    $roles = collect($this->getJson('/api/v1/admin/roles')->json('data'));

    expect($roles->firstWhere('slug', 'admin')['assignable'])->toBeFalse();
    expect($roles->firstWhere('slug', 'manager')['assignable'])->toBeFalse();
    expect($roles->firstWhere('slug', 'order_manager')['assignable'])->toBeTrue();
    expect($roles->firstWhere('slug', 'content_manager')['assignable'])->toBeFalse();
});

it('403s someone without users.assign_roles', function (): void {
    staffWith(['dashboard.view', 'orders.view']);
    $this->getJson('/api/v1/admin/roles')->assertStatus(403);
});
