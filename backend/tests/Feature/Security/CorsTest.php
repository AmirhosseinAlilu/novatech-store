<?php

it('configures allowed and exposed headers correctly', function () {
    $allowed = config('cors.allowed_headers');
    $exposed = config('cors.exposed_headers');

    expect($allowed)->toContain('X-Request-Id')
        ->and($allowed)->toContain('Idempotency-Key')
        ->and($exposed)->toContain('Retry-After')
        ->and($exposed)->toContain('X-Request-Id')
        ->and($exposed)->toContain('Idempotent-Replayed')
        ->and(config('cors.max_age'))->toBe(600);
});

it('does not allow disallowed origin access', function () {
    $response = $this->withHeaders([
        'Origin' => 'http://disallowed-attacker.com',
        'Access-Control-Request-Method' => 'POST',
    ])->options('/api/v1/auth/login');

    // Never reflects the disallowed origin
    expect($response->headers->get('Access-Control-Allow-Origin'))->not->toBe('http://disallowed-attacker.com');
});

it('omits access control allow origin header when multiple origins are configured and origin is not matched', function () {
    config()->set('cors.allowed_origins', [
        'http://localhost:5173',
        'http://127.0.0.1:5173',
    ]);

    $response = $this->withHeaders([
        'Origin' => 'http://disallowed-attacker.com',
        'Access-Control-Request-Method' => 'POST',
    ])->options('/api/v1/auth/login');

    $response->assertHeaderMissing('Access-Control-Allow-Origin');
});
