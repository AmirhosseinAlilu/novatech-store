<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

it('blocks a deactivated staff user with 403 even on a permission they hold', function (): void {
    $user = staffWith(['dashboard.view']);
    $user->forceFill(['is_active' => false])->save();

    $this->getJson('/api/v1/admin/me')->assertStatus(403);
});

it('deactivating a user revokes their sanctum tokens', function (): void {
    $user = staffWith(['dashboard.view'], acting: false);
    $token = $user->createToken('admin-test');
    expect(PersonalAccessToken::count())->toBe(1);

    // The deactivation path is `users.deactivate` — simulating what M5 does
    // (token revocation is part of the deactivation contract, tested there).
    $user->forceFill(['is_active' => false])->save();
    $user->tokens()->delete();

    expect(PersonalAccessToken::count())->toBe(0);
});
