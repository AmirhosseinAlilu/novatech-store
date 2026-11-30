<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\AdminPermissionsSeeder;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(AdminPermissionsSeeder::class));

it('reports an admin as holding every permission and the admin bundle', function (): void {
    staffAdmin();
    $this->getJson('/api/v1/admin/me')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.role', 'admin')
        ->assertJsonPath('data.roles', ['admin'])
        ->assertJsonCount(count(\App\Support\Admin\AdminPermissions::ALL), 'data.permissions');
});

it('reports a support user with a matching bundle as that role', function (): void {
    staffWith(\App\Support\Admin\AdminPermissions::rolePermissions('order_manager'));
    $this->getJson('/api/v1/admin/me')
        ->assertOk()
        ->assertJsonPath('data.roles', ['order_manager'])
        ->assertJsonPath('data.user.role', 'support');
});

it('reports a support user with a partial bundle as holding no named role', function (): void {
    staffWith(['orders.view', 'dashboard.view']);
    $this->getJson('/api/v1/admin/me')
        ->assertOk()
        ->assertJsonPath('data.roles', []);
});

it('403s a guest', function (): void {
    $this->getJson('/api/v1/admin/me')->assertStatus(401);
});

it('403s a customer', function (): void {
    test()->actingAs(\App\Models\User::factory()->create(), 'web');
    $this->getJson('/api/v1/admin/me')->assertStatus(403);
});
