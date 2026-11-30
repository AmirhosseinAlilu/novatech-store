<?php

use App\Console\Commands\CreateAdminCommand;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates an admin via password-env with audit log and verified flag', function () {
    putenv('SHOP_ADMIN_TEST_PASS=SuperSecure123456');

    $this->artisan(CreateAdminCommand::class, [
        'email' => 'admin@shop.test',
        '--name' => 'Store Owner',
        '--password-env' => 'SHOP_ADMIN_TEST_PASS',
        '--verified' => true,
    ])->assertExitCode(0);

    $user = User::where('email', 'admin@shop.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Store Owner')
        ->and($user->role)->toBe(UserRole::Admin)
        ->and($user->email_verified_at)->not->toBeNull();

    $audit = AuditLog::where('action', 'admin.created')->where('entity_id', $user->id)->first();
    expect($audit)->not->toBeNull()
        ->and($audit->metadata['email'])->toBe('admin@shop.test');

    putenv('SHOP_ADMIN_TEST_PASS');
});

it('refuses duplicate user unless --promote is specified', function () {
    User::factory()->create(['email' => 'existing@shop.test', 'role' => UserRole::Customer]);
    putenv('SHOP_ADMIN_TEST_PASS=SuperSecure123456');

    // Without --promote
    $this->artisan(CreateAdminCommand::class, [
        'email' => 'existing@shop.test',
        '--password-env' => 'SHOP_ADMIN_TEST_PASS',
    ])->assertExitCode(1);

    // With --promote
    $this->artisan(CreateAdminCommand::class, [
        'email' => 'existing@shop.test',
        '--password-env' => 'SHOP_ADMIN_TEST_PASS',
        '--promote' => true,
    ])->assertExitCode(0);

    $user = User::where('email', 'existing@shop.test')->first();
    expect($user->role)->toBe(UserRole::Admin);

    $audit = AuditLog::where('action', 'admin.promoted')->where('entity_id', $user->id)->first();
    expect($audit)->not->toBeNull();

    putenv('SHOP_ADMIN_TEST_PASS');
});

it('rejects passwords violating complexity policy', function () {
    putenv('SHOP_ADMIN_TEST_PASS=short');

    $this->artisan(CreateAdminCommand::class, [
        'email' => 'invalid@shop.test',
        '--password-env' => 'SHOP_ADMIN_TEST_PASS',
    ])->assertExitCode(1);

    expect(User::where('email', 'invalid@shop.test')->exists())->toBeFalse();

    putenv('SHOP_ADMIN_TEST_PASS');
});
