<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('enforces password defaults requiring at least 8 characters with letters and numbers', function () {
    $response = $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test-complexity@example.com',
            'password' => 'onlyletters',
            'password_confirmation' => 'onlyletters',
        ]);

    $response->assertStatus(422);
    $errors = $response->json('errors');
    expect(collect($errors)->pluck('field')->contains('password'))->toBeTrue();

    $responseShort = $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test-complexity@example.com',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ]);

    $responseShort->assertStatus(422);
    $errorsShort = $responseShort->json('errors');
    expect(collect($errorsShort)->pluck('field')->contains('password'))->toBeTrue();
});

it('revokes all personal access tokens when user changes password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('CurrentPassword123'),
    ]);

    $token1 = $user->createToken('device-1')->plainTextToken;
    $token2 = $user->createToken('device-2')->plainTextToken;

    expect($user->tokens()->count())->toBe(2);

    $response = $this->actingAs($user)
        ->putJson('/api/v1/auth/password', [
            'current_password' => 'CurrentPassword123',
            'password' => 'NewPassword456',
            'password_confirmation' => 'NewPassword456',
        ]);

    $response->assertOk();
    expect($user->fresh()->tokens()->count())->toBe(0);
});

it('evaluates dummy bcrypt hash to equalise timing on nonexistent user login attempts', function () {
    Hash::spy();

    $this->withHeader('Origin', 'http://localhost:5173')->postJson('/api/v1/auth/login', [
        'email' => 'nonexistent-ghost-user@example.com',
        'password' => 'AttemptedPassword123',
    ]);

    Hash::shouldHaveReceived('check')->with('AttemptedPassword123', \Mockery::type('string'));
});
