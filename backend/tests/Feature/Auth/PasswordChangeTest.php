<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('requires the current password', function () {
    $user = $this->customer();
    $this->signIn($user);

    $this->spa()->putJson('/api/v1/auth/password', [
        'current_password' => 'not-my-password',
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
    ])
        ->assertStatus(422)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'The password is incorrect.',
                    'field' => 'current_password',
                ],
            ],
        ]);

    expect(Hash::check('correct-horse-1', $user->fresh()->password))->toBeTrue();
});

it('refuses a change that changes nothing', function () {
    $user = $this->customer();
    $this->signIn($user);

    $this->spa()->putJson('/api/v1/auth/password', [
        'current_password' => 'correct-horse-1',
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
                    'message' => 'The password field and current password must be different.',
                    'field' => 'password',
                ],
            ],
        ]);

    expect(Hash::check('correct-horse-1', $user->fresh()->password))->toBeTrue();
});

it('changes the password, keeps this device in and signs the others out', function () {
    $user = $this->customer();
    $this->signIn($user);
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')->assertOk();

    // Sanctum stamps an HMAC of the password hash into every session. This is
    // the value another device would be holding.
    $hashBeforeTheChange = $this->app['session']->get('password_hash_web');
    expect($hashBeforeTheChange)->toBeString();

    $this->spa()->putJson('/api/v1/auth/password', [
        'current_password' => 'correct-horse-1',
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
    ])
        ->assertOk()
        ->assertJsonPath('data.message', 'Your password has been changed.');

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeTrue();

    // The device that made the change picks up the new hash from the response.
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')->assertOk();

    // A device that did not is refused on its next request, without any code of
    // ours: it is still holding the pre-change hash.
    $this->app['session']->put('password_hash_web', $hashBeforeTheChange);
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')->assertStatus(401);

    // The old password is dead; the new one is what the account takes.
    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])->assertStatus(422);

    $this->signIn($user, 'brand-new-pass-1');
});
