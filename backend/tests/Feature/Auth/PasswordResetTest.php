<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('mails a link to the SPA, and that link resets the password', function () {
    // No Notification::fake() here: this test is about the message a customer
    // actually receives. The array mailer keeps it out of the log.
    $user = $this->customer();

    $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

    $messages = Mail::mailer()->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);

    $body = (string) ($messages->first()->getOriginalMessage()->getHtmlBody() ?? '');

    // The link has to point at the SPA: the API has no password-reset page, and
    // a link to a missing route used to fail the whole request.
    expect($body)->toContain('http://localhost:5173/reset-password?');

    preg_match('#reset-password\?token=([A-Za-z0-9]+)#', $body, $matches);
    $token = $matches[1] ?? '';

    expect($token)->toHaveLength(64);

    $this->spa()->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
    ])
        ->assertOk()
        ->assertJsonPath('data.message', 'Your password has been reset. You can now sign in.');

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeTrue();

    // One-shot: the same token cannot be spent twice.
    $this->spa()->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'another-pass-1',
        'password_confirmation' => 'another-pass-1',
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.message', 'This password reset token is invalid or has expired.');

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeTrue();

    // And signing in takes the new password, not the old one.
    $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
    ])->assertStatus(422);

    $this->signIn($user, 'brand-new-pass-1');
});

it('answers an address that exists and one that does not identically', function () {
    Notification::fake();

    $user = $this->customer();

    $envelope = [
        'success' => true,
        'data' => ['message' => 'If an account exists for that email address, a password reset link has been sent.'],
        'meta' => [],
        'errors' => [],
    ];

    $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
        ->assertOk()->assertExactJson($envelope);

    $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()->assertExactJson($envelope);

    // Asked again straight away, the broker throttles the send — and the answer
    // still must not change, or it would give the account away.
    $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
        ->assertOk()->assertExactJson($envelope);

    Notification::assertSentToTimes($user, ResetPassword::class, 1);
    Notification::assertCount(1);
});

it('rejects a token that was never issued, and one for an address that does not exist', function () {
    $user = $this->customer();

    $envelope = [
        'success' => false,
        'data' => null,
        'meta' => [],
        'errors' => [
            [
                'code' => 'VALIDATION_ERROR',
                'message' => 'This password reset token is invalid or has expired.',
                'field' => 'email',
            ],
        ],
    ];

    $payload = [
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
    ];

    $this->spa()->postJson('/api/v1/auth/reset-password', [
        ...$payload, 'token' => 'not-a-real-token', 'email' => $user->email,
    ])->assertStatus(422)->assertExactJson($envelope);

    // Same answer for an address nobody holds, so the endpoint cannot be used
    // to find out which addresses are registered.
    $this->spa()->postJson('/api/v1/auth/reset-password', [
        ...$payload, 'token' => 'not-a-real-token', 'email' => 'nobody@example.com',
    ])->assertStatus(422)->assertExactJson($envelope);

    expect(Hash::check('correct-horse-1', $user->fresh()->password))->toBeTrue();
});

it('rejects a token that has expired', function () {
    Notification::fake();

    $user = $this->customer();
    $token = $this->requestResetToken($user);

    // config('auth.passwords.users.expire') is 60 minutes.
    DB::table('password_reset_tokens')->update(['created_at' => now()->subMinutes(61)]);

    $this->spa()->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.message', 'This password reset token is invalid or has expired.');

    expect(Hash::check('correct-horse-1', $user->fresh()->password))->toBeTrue();
});

it('does not leave a session from before the reset signed in', function () {
    Notification::fake();

    $user = $this->customer();
    $this->signIn($user);
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')->assertOk();

    $token = $this->requestResetToken($user);

    $this->spa()->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
    ])->assertOk();

    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')->assertStatus(401);
});
