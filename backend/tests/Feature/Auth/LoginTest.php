<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('signs a customer in and hands back their own profile', function () {
    $user = $this->customer();

    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.role', 'customer')
        ->assertJsonPath('meta', [])
        ->assertJsonPath('errors', []);

    $this->assertAuthenticatedAs($user, 'web');

    // The session, not a guard cache, is what keeps them signed in.
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('answers a wrong password and an unknown address identically', function () {
    $user = $this->customer();

    $envelope = [
        'success' => false,
        'data' => null,
        'meta' => [],
        'errors' => [
            [
                'code' => 'VALIDATION_ERROR',
                'message' => 'These credentials do not match our records.',
                'field' => 'email',
            ],
        ],
    ];

    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'not-the-password',
    ])->assertStatus(422)->assertExactJson($envelope);

    // Same status, same code, same message: the endpoint must not admit which
    // addresses exist.
    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'not-the-password',
    ])->assertStatus(422)->assertExactJson($envelope);

    $this->assertGuest('web');
    expect($user->fresh()->password)->toBe($user->password);
});

it('locks out a run of failures, and the right password does not lift it', function () {
    $user = $this->customer();

    foreach (range(1, 5) as $attempt) {
        $this->spa()->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'not-the-password',
        ])->assertStatus(422);
    }

    $locked = $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'not-the-password',
    ]);

    $locked->assertStatus(429)
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.0.code', 'TOO_MANY_REQUESTS')
        ->assertJsonPath('errors.0.field', null)
        ->assertHeader('Retry-After');

    expect($locked->json('errors.0.message'))
        ->toMatch('/^Too many login attempts\. Please try again in \d+ seconds\.$/');

    // A guesser who happens to land on the real password is still out.
    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])->assertStatus(429);

    $this->assertGuest('web');
});

it('does not lock out a different address from the same machine', function () {
    $user = $this->customer();

    foreach (range(1, 5) as $attempt) {
        $this->spa()->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'not-the-password',
        ])->assertStatus(422);
    }

    // The lockout is keyed by address + IP, so one address cannot be used to
    // deny service to another from the same machine.
    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])->assertOk();
});

it('sets a remember cookie only when the customer asks for one', function () {
    $user = $this->customer();

    $plain = $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])->assertOk();

    expect($this->cookieNames($plain)->contains(fn (string $name) => str_starts_with($name, 'remember_web_')))
        ->toBeFalse();

    $remembered = $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
        'remember' => true,
    ])->assertOk();

    expect($this->cookieNames($remembered)->contains(fn (string $name) => str_starts_with($name, 'remember_web_')))
        ->toBeTrue();
});
