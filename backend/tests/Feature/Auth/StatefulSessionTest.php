<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

/*
 * The session-cookie handshake the SPA has to perform before it can sign in.
 *
 * Sanctum only applies the session and CSRF middleware to requests whose Origin
 * (or Referer) matches SANCTUM_STATEFUL_DOMAINS. These tests pin both halves of
 * that rule: an origin we know gets cookies, an origin we do not gets a 400
 * instead of an authentication that silently cannot work.
 */

it('hands the SPA the cookies it needs to start a session', function () {
    $response = $this->get('/sanctum/csrf-cookie');

    $response->assertNoContent();

    expect($this->cookieNames($response))
        ->toContain('XSRF-TOKEN')
        ->toContain(config('session.cookie'));
});

it('refuses to start a session for a request from an unknown origin', function (string $uri) {
    $this->postJson($uri, [])
        ->assertStatus(400)
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                [
                    'code' => 'BAD_REQUEST',
                    'message' => 'This endpoint authenticates with a session cookie. Send the request '
                        .'from an origin listed in SANCTUM_STATEFUL_DOMAINS and see docs/api/overview.md '
                        .'for the CSRF handshake.',
                    'field' => null,
                ],
            ],
        ]);
})->with([
    '/api/v1/auth/login',
    '/api/v1/auth/register',
]);

it('answers a stale CSRF token with 419, not a 500', function () {
    // A long-idle tab posts with an X-XSRF-TOKEN the session no longer holds.
    // That must read as "re-fetch /sanctum/csrf-cookie and retry", not as "the
    // server is broken" — so this is a contract, not an implementation detail.
    //
    // It cannot be driven over HTTP here: ValidateCsrfToken short-circuits under
    // PHPUnit (runningUnitTests()), so the suite never reaches the mismatch. The
    // handler is driven directly with the exception the framework raises, which
    // is also what proves the ordering: the framework wraps TokenMismatchException
    // into HttpException(419) *before* the API renderer sees it.
    $response = app(ExceptionHandler::class)->render(
        Request::create('/api/v1/auth/login', 'POST'),
        new TokenMismatchException('CSRF token mismatch.'),
    );

    expect($response->getStatusCode())->toBe(419)
        ->and(json_decode($response->getContent(), true))->toBe([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                ['code' => 'HTTP_ERROR', 'message' => 'CSRF token mismatch.', 'field' => null],
            ],
        ]);
});
