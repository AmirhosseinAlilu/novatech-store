<?php

use App\Exceptions\ApiExceptionRenderer;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| Phase 2 foundation test — every API failure uses one envelope and one set
| of status codes (ADR-007, docs/api/overview.md).
|--------------------------------------------------------------------------
*/

it('returns the error envelope for an unknown api route', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertExactJson([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [[
                'code' => 'NOT_FOUND',
                'message' => 'The requested resource was not found.',
                'field' => null,
            ]],
        ]);
});

it('returns 405 with the error envelope for an unsupported method', function () {
    // A non-stateful host keeps Sanctum's CSRF middleware out of the way, so
    // the routing exception itself is what gets asserted.
    $this->postJson('http://api.shop.test/api/v1/health')
        ->assertStatus(405)
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.0.code', 'METHOD_NOT_ALLOWED');
});

it('renders validation failures as 422 with one error per field message', function () {
    $exception = ValidationException::withMessages([
        'email' => ['The email field is required.'],
        'password' => ['The password field must be at least 8 characters.'],
    ]);

    $response = (new ApiExceptionRenderer)($exception, Request::create('/api/v1/anything', 'POST'));

    expect($response->getStatusCode())->toBe(422)
        ->and(json_decode($response->getContent(), true))->toBe([
            'success' => false,
            'data' => null,
            'meta' => [],
            'errors' => [
                ['code' => 'VALIDATION_ERROR', 'message' => 'The email field is required.', 'field' => 'email'],
                ['code' => 'VALIDATION_ERROR', 'message' => 'The password field must be at least 8 characters.', 'field' => 'password'],
            ],
        ]);
});

it('leaves non-api requests to the framework renderer', function () {
    $response = (new ApiExceptionRenderer)(
        new RuntimeException('boom'),
        Request::create('/some-web-page'),
    );

    expect($response)->toBeNull();
});

it('never leaks internals in a production response', function () {
    config()->set('app.debug', false);

    $response = (new ApiExceptionRenderer)(
        new RuntimeException('SQLSTATE[42S02]: Base table or view not found: shop.secret_table'),
        Request::create('/api/v1/anything'),
    );

    $payload = json_decode($response->getContent(), true);

    expect($response->getStatusCode())->toBe(500)
        ->and($payload['errors'][0]['code'])->toBe('SERVER_ERROR')
        ->and($payload['errors'][0])->not->toHaveKey('debug')
        ->and($response->getContent())->not->toContain('SQLSTATE')
        ->and($response->getContent())->not->toContain('secret_table');
});

it('adds debug context to unexpected errors only while APP_DEBUG is on', function () {
    config()->set('app.debug', true);

    $response = (new ApiExceptionRenderer)(
        new RuntimeException('boom'),
        Request::create('/api/v1/anything'),
    );

    expect(json_decode($response->getContent(), true)['errors'][0]['debug'])
        ->toMatchArray(['exception' => RuntimeException::class, 'message' => 'boom']);
});
