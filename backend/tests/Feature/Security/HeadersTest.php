<?php

use App\Models\User;
use Illuminate\Support\Str;

it('attaches standard security headers to api responses', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-site');
});

it('generates a valid uuid for X-Request-Id and echoes it back', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk();
    $requestId = $response->headers->get('X-Request-Id');
    expect($requestId)->not->toBeNull()
        ->and(Str::isUuid($requestId))->toBeTrue();
});

it('preserves an incoming valid uuid for X-Request-Id', function () {
    $incomingUuid = Str::uuid()->toString();

    $response = $this->withHeader('X-Request-Id', $incomingUuid)
        ->getJson('/api/v1/health');

    $response->assertOk()
        ->assertHeader('X-Request-Id', $incomingUuid);
});

it('delivers CSP headers and responds to mode changes', function () {
    config()->set('security.csp.mode', 'report-only');
    $response = $this->get('/');
    $response->assertHeader('Content-Security-Policy-Report-Only');

    config()->set('security.csp.mode', 'enforce');
    $responseEnforce = $this->get('/');
    $responseEnforce->assertHeader('Content-Security-Policy');
});

it('enforces no-store and private cache headers on authenticated user requests', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/auth/me');

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('handles csp violation reports up to 8KB and returns 204', function () {
    $payload = [
        'csp-report' => [
            'document-uri' => 'https://example.com/shop',
            'blocked-uri' => 'http://evil.com/malicious.js',
            'violated-directive' => 'script-src',
            'effective-directive' => 'script-src',
        ],
    ];

    $response = $this->postJson('/api/v1/csp-report', $payload);

    $response->assertNoContent();
});

it('silently drops csp reports exceeding the 8KB limit', function () {
    $hugePayload = [
        'csp-report' => [
            'document-uri' => 'https://example.com/shop',
            'bloat' => str_repeat('A', 9000),
        ],
    ];

    $response = $this->call('POST', '/api/v1/csp-report', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], json_encode($hugePayload));

    $response->assertNoContent();
});
