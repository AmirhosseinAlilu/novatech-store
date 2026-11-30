<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\Cookie;

uses(RefreshDatabase::class);

it('ends the session it was called from', function () {
    $user = $this->customer();
    $this->signIn($user);

    $csrfBefore = $this->app['session']->token();

    $this->spa()->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'data' => null,
            'meta' => [],
            'errors' => [],
        ]);

    // The CSRF token rotates with the session, so the SPA has to fetch a fresh
    // one from /sanctum/csrf-cookie before its next write.
    expect($this->app['session']->token())->not->toBe($csrfBefore);

    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')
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

    // The account is not locked out of anything by having logged out.
    $this->signIn($user);
    $this->forgetGuards();
    $this->spa()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
});

it('clears the remember cookie of a remembered session', function () {
    $user = $this->customer();

    $login = $this->spa()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse-1',
        'remember' => true,
    ])->assertOk();

    $recaller = collect($login->headers->getCookies())
        ->first(fn (Cookie $cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

    expect($recaller)->not->toBeNull();

    // A browser sends the cookie back on the way out — that is what tells the
    // guard which cookie to forget. This client keeps no cookie jar, so the
    // cookie is replayed by hand, exactly as it was received (encrypted).
    // withCredentials() is what lets a JSON request carry cookies at all; the
    // SPA needs the same flag on its XHRs.
    $response = $this->withCredentials()
        ->disableCookieEncryption()
        ->withCookie($recaller->getName(), $recaller->getValue())
        ->spa()
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    // Expired rather than merely emptied: "stay signed in" must not outlive a
    // logout on a shared machine.
    $response->assertCookieExpired($recaller->getName());
});
