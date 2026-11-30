<?php

use App\Support\Security\CidrMatcher;

it('matches exact ipv4 and ipv6 addresses', function () {
    expect(CidrMatcher::match('192.168.1.5', ['192.168.1.5']))->toBeTrue()
        ->and(CidrMatcher::match('192.168.1.6', ['192.168.1.5']))->toBeFalse()
        ->and(CidrMatcher::match('::1', ['::1']))->toBeTrue()
        ->and(CidrMatcher::match('2001:db8::1', ['2001:db8::1']))->toBeTrue()
        ->and(CidrMatcher::match('2001:db8::2', ['2001:db8::1']))->toBeFalse();
});

it('matches ipv4 cidr ranges', function () {
    $allowlist = ['10.0.0.0/8', '192.168.1.0/24'];

    expect(CidrMatcher::match('10.254.1.2', $allowlist))->toBeTrue()
        ->and(CidrMatcher::match('192.168.1.100', $allowlist))->toBeTrue()
        ->and(CidrMatcher::match('192.168.2.1', $allowlist))->toBeFalse()
        ->and(CidrMatcher::match('172.16.0.1', $allowlist))->toBeFalse();
});

it('matches ipv6 cidr ranges', function () {
    $allowlist = ['2001:db8::/32'];

    expect(CidrMatcher::match('2001:db8:ffff::1', $allowlist))->toBeTrue()
        ->and(CidrMatcher::match('2001:db9::1', $allowlist))->toBeFalse();
});

it('allows everything when allowlist is empty', function () {
    expect(CidrMatcher::match('1.2.3.4', []))->toBeTrue()
        ->and(CidrMatcher::match('::1', []))->toBeTrue();
});

it('handles invalid ip or cidr format safely without throwing exceptions', function () {
    expect(CidrMatcher::match('not-an-ip', ['10.0.0.0/24']))->toBeFalse()
        ->and(CidrMatcher::match('10.0.0.1', ['invalid-cidr']))->toBeFalse()
        ->and(CidrMatcher::match('10.0.0.1', ['10.0.0.0/999']))->toBeFalse();
});
