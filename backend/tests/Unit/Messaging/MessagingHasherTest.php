<?php

use App\Services\Messaging\MessagingHasher;

it('enforces domain separation across different contexts', function () {
    $hasher = new MessagingHasher('secret-key-at-least-32-chars-long-12345');
    $input = 'sample_target_identifier';

    $phoneHash = $hasher->hash('phone', $input);
    $otpHash = $hasher->hash('otp', $input);
    $emailHash = $hasher->hash('email', $input);
    $unsubHash = $hasher->hash('unsubscribe', $input);

    expect($phoneHash)->toHaveLength(64);
    expect($otpHash)->toHaveLength(64);
    expect($emailHash)->toHaveLength(64);
    expect($unsubHash)->toHaveLength(64);

    // All must be mutually distinct despite identical input
    expect($phoneHash)->not->toBe($otpHash);
    expect($phoneHash)->not->toBe($emailHash);
    expect($phoneHash)->not->toBe($unsubHash);
    expect($otpHash)->not->toBe($emailHash);
});

it('rejects unknown domain contexts', function () {
    $hasher = new MessagingHasher('secret-key-at-least-32-chars-long-12345');
    $hasher->hash('unknown_domain', 'test');
})->throws(InvalidArgumentException::class);

it('verifies constant-time equality', function () {
    $hasher = new MessagingHasher('secret-key-at-least-32-chars-long-12345');
    $hash = $hasher->hash('phone', '+15551234567');

    expect($hasher->verify('phone', '+15551234567', $hash))->toBeTrue();
    expect($hasher->verify('phone', '+15551234568', $hash))->toBeFalse();
    expect($hasher->verify('otp', '+15551234567', $hash))->toBeFalse();
});
