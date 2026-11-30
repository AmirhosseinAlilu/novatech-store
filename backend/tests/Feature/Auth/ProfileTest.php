<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns the signed-in customer their own profile', function () {
    $user = $this->customer(['name' => 'Sara Ahmadi']);
    $this->signIn($user);
    $this->forgetGuards();

    $response = $this->spa()->getJson('/api/v1/auth/me');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.name', 'Sara Ahmadi')
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.role', 'customer')
        ->assertJsonPath('meta', [])
        ->assertJsonPath('errors', []);

    expect(array_keys($response->json('data')))->toBe([
        'id', 'name', 'email', 'role', 'verified_phone_masked', 'has_verified_phone', 'email_verified_at', 'created_at', 'updated_at',
    ]);
});

it('never puts the password hash or the remember token in a user payload', function () {
    $user = $this->customer();
    $this->signIn($user);
    $this->forgetGuards();

    $payload = $this->spa()->getJson('/api/v1/auth/me')->assertOk()->getContent();

    expect($payload)
        ->not->toContain($user->password)
        ->not->toContain((string) $user->remember_token)
        ->not->toContain('remember_token')
        ->not->toContain('password');
});

it('rejects a guest on everything that needs a session', function (string $method, string $uri) {
    $this->spa()->json($method, $uri)
        ->assertStatus(401)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Authentication is required.',
                    'field' => null,
                ],
            ],
        ]);
})->with([
    ['GET', '/api/v1/auth/me'],
    ['POST', '/api/v1/auth/logout'],
    ['PUT', '/api/v1/auth/password'],
]);

it('rejects a protected request that carries no session at all', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertStatus(401)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Authentication is required.',
                    'field' => null,
                ],
            ],
        ]);
});
