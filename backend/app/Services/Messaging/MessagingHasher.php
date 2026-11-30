<?php

namespace App\Services\Messaging;

use InvalidArgumentException;

final class MessagingHasher
{
    public const ALLOWED_DOMAINS = [
        'phone',
        'otp',
        'email',
        'unsubscribe',
    ];

    private string $key;

    public function __construct(?string $key = null)
    {
        $this->key = $key ?: (string) config('messaging.hash_key', config('app.key'));
    }

    /**
     * Compute a domain-separated HMAC-SHA256 hash.
     */
    public function hash(string $domain, string $value): string
    {
        if (! in_array($domain, self::ALLOWED_DOMAINS, true)) {
            throw new InvalidArgumentException("Unsupported messaging hash domain: [{$domain}].");
        }

        return hash_hmac('sha256', "{$domain}:{$value}", $this->key);
    }

    /**
     * Verify a value against an expected hash in constant time.
     */
    public function verify(string $domain, string $value, string $expectedHash): bool
    {
        if (! in_array($domain, self::ALLOWED_DOMAINS, true)) {
            return false;
        }

        $calculated = $this->hash($domain, $value);

        return hash_equals($calculated, $expectedHash);
    }

    /**
     * Compute HMAC for an OTP challenge: HMAC(key, "otp|{challengeId}|{phoneHash}|{code}")
     */
    public function hashOtp(string $challengeId, string $phoneHash, string $code): string
    {
        return hash_hmac('sha256', "otp|{$challengeId}|{$phoneHash}|{$code}", $this->key);
    }

    /**
     * Verify OTP code against expected hash in constant time.
     */
    public function verifyOtp(string $challengeId, string $phoneHash, string $code, string $expectedHash): bool
    {
        return hash_equals($this->hashOtp($challengeId, $phoneHash, $code), $expectedHash);
    }

    /**
     * Return a dummy hash for timing equalization.
     */
    public function dummyHash(): string
    {
        return hash_hmac('sha256', 'dummy-otp-hash-timing-equalization', $this->key);
    }
}
