<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('registers a customer and signs them straight in', function () {
    $response = $this->spa()->postJson('/api/v1/auth/register', [
        'name' => 'Sara Ahmadi',
        'email' => 'sara@example.com',
        'password' => 'correct-horse-1',
        'password_confirmation' => 'correct-horse-1',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.name', 'Sara Ahmadi')
        ->assertJsonPath('data.email', 'sara@example.com')
        ->assertJsonPath('data.role', 'customer')
        ->assertJsonPath('data.email_verified_at', null)
        ->assertJsonPath('meta', [])
        ->assertJsonPath('errors', []);

    // Exact key set, so a new column on `users` cannot reach the API unnoticed.
    expect(array_keys($response->json('data')))->toBe([
        'id', 'name', 'email', 'role', 'verified_phone_masked', 'has_verified_phone', 'email_verified_at', 'created_at', 'updated_at',
    ]);

    $user = User::sole();

    expect($user->role)->toBe(UserRole::Customer)
        ->and($user->password)->not->toBe('correct-horse-1')
        ->and(Hash::check('correct-horse-1', $user->password))->toBeTrue();

    // Registering signed them in: a guard set with no memory of it still finds them.
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('answers an empty payload with one entry per required field', function () {
    $this->spa()->postJson('/api/v1/auth/register', [])
        ->assertStatus(422)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                ['code' => 'VALIDATION_ERROR', 'message' => 'The name field is required.', 'field' => 'name'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The email field is required.', 'field' => 'email'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The password field is required.', 'field' => 'password'],
            ],
        ]);

    expect(User::count())->toBe(0);
});

it('answers an unusable payload with one entry per broken rule', function () {
    $this->spa()->postJson('/api/v1/auth/register', [
        'name' => 'A',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])
        ->assertStatus(422)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                ['code' => 'VALIDATION_ERROR', 'message' => 'The name field must be at least 2 characters.', 'field' => 'name'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The email field must be a valid email address.', 'field' => 'email'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The password field confirmation does not match.', 'field' => 'password'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The password field must be at least 8 characters.', 'field' => 'password'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The password field must contain at least one number.', 'field' => 'password'],
            ],
        ]);

    expect(User::count())->toBe(0);
});

it('refuses an address that is already registered', function () {
    $this->customer(['email' => 'sara@example.com']);

    $this->spa()->postJson('/api/v1/auth/register', [
        'name' => 'Sara Again',
        'email' => 'sara@example.com',
        'password' => 'correct-horse-1',
        'password_confirmation' => 'correct-horse-1',
    ])
        ->assertStatus(422)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'The email has already been taken.',
                    'field' => 'email',
                ],
            ],
        ]);

    expect(User::count())->toBe(1);
});

it('refuses an address that is already registered in another case', function () {
    $this->customer(['email' => 'sara@example.com']);

    $this->spa()->postJson('/api/v1/auth/register', [
        'name' => 'Sara Again',
        'email' => 'SARA@example.com',
        'password' => 'correct-horse-1',
        'password_confirmation' => 'correct-horse-1',
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.message', 'The email has already been taken.');

    expect(User::count())->toBe(1);
});

it('ignores a privileged role smuggled into a public payload', function () {
    $response = $this->spa()->postJson('/api/v1/auth/register', [
        'name' => 'Mallory',
        'email' => 'mallory@example.com',
        'password' => 'correct-horse-1',
        'password_confirmation' => 'correct-horse-1',
        // None of these are accepted from a public sign-up.
        'role' => 'admin',
        'is_admin' => true,
        'email_verified_at' => now()->toISOString(),
    ]);

    $response->assertCreated()->assertJsonPath('data.role', 'customer');

    $user = User::sole();

    expect($user->role)->toBe(UserRole::Customer)
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->hasRole(UserRole::Admin))->toBeFalse();
});
