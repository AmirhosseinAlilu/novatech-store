<?php

use App\Services\Integrations\WebhookUrlGuard;

beforeEach(function () {
    config(['integrations.webhooks.allowed_private_hosts' => []]);
});

afterEach(function () {
    WebhookUrlGuard::setResolver(null);
});

it('rejects urls with non-https schemes and userinfo', function () {
    expect(WebhookUrlGuard::validate('http://example.com/webhook')['valid'])->toBeFalse()
        ->and(WebhookUrlGuard::validate('ftp://example.com/webhook')['valid'])->toBeFalse()
        ->and(WebhookUrlGuard::validate('https://user:pass@example.com/webhook')['valid'])->toBeFalse();
});

it('rejects private, loopback, and cloud metadata ip addresses', function () {
    $blocked = [
        'https://127.0.0.1/webhook',
        'https://10.0.0.1/webhook',
        'https://192.168.1.1/webhook',
        'https://172.16.0.1/webhook',
        'https://169.254.169.254/latest/meta-data', // AWS/GCP metadata
        'https://0.0.0.0/webhook',
        'https://[::1]/webhook',
        'https://[fc00::1]/webhook',
        'https://[fe80::1]/webhook',
    ];

    foreach ($blocked as $url) {
        $res = WebhookUrlGuard::validate($url);
        expect($res['valid'])->toBeFalse("Expected {$url} to be blocked by SSRF guard.");
    }
});

it('rejects obfuscated decimal, octal, and hex ip spellings', function () {
    $obfuscated = [
        'https://2130706433/webhook',      // 127.0.0.1 in decimal
        'https://0177.0.0.1/webhook',      // Octal
        'https://0x7f000001/webhook',      // Hex
        'https://0x7f.0.0.1/webhook',      // Mixed hex
    ];

    foreach ($obfuscated as $url) {
        $res = WebhookUrlGuard::validate($url);
        expect($res['valid'])->toBeFalse("Expected obfuscated {$url} to be blocked.");
    }
});

it('defeats dns rebinding by pinning connection to validated ip', function () {
    // Resolver resolves safe public IP
    WebhookUrlGuard::setResolver(fn ($host) => ['93.184.216.34']);

    $res = WebhookUrlGuard::validate('https://safe-domain.com/webhook');
    expect($res['valid'])->toBeTrue()
        ->and($res['resolved_ip'])->toBe('93.184.216.34')
        ->and($res['host'])->toBe('safe-domain.com')
        ->and($res['port'])->toBe(443);

    // If resolver answers with private IP on rebind attempt, guard rejects
    WebhookUrlGuard::setResolver(fn ($host) => ['127.0.0.1']);
    $resRebind = WebhookUrlGuard::validate('https://rebound-domain.com/webhook');
    expect($resRebind['valid'])->toBeFalse();
});

it('permits private hosts when explicitly allowed in testing/dev environments', function () {
    config(['integrations.webhooks.allowed_private_hosts' => ['localhost', '127.0.0.1']]);

    $res = WebhookUrlGuard::validate('http://localhost:5678/webhook');
    expect($res['valid'])->toBeTrue()
        ->and($res['host'])->toBe('localhost')
        ->and($res['port'])->toBe(5678);
});
