<?php

namespace App\Services\Messaging;

final class UnsubscribeToken
{
    /**
     * Generate an HMAC-signed unsubscribe token.
     */
    public static function generate(
        string $channel,
        string $recipientHash,
        int $ttlSeconds = 2592000 // 30 days
    ): string {
        $secret = (string) config('messaging.hash_key', config('app.key'));
        $expiresAt = time() + $ttlSeconds;

        $payload = "{$channel}|{$recipientHash}|{$expiresAt}";
        $signature = hash_hmac('sha256', "unsubscribe:{$payload}", $secret);

        $combined = "{$payload}|{$signature}";

        return rtrim(strtr(base64_encode($combined), '+/', '-_'), '=');
    }

    /**
     * Validate token, verify signature, and ensure token has not expired.
     * Returns null if invalid or expired.
     *
     * @return array{channel: string, recipient_hash: string, expires_at: int}|null
     */
    public static function parse(string $token): ?array
    {
        $decoded = base64_decode(strtr($token, '-_', '+/'), true);
        if ($decoded === false) {
            return null;
        }

        $parts = explode('|', $decoded);
        if (count($parts) !== 4) {
            return null;
        }

        [$channel, $recipientHash, $expiresAtStr, $signature] = $parts;
        $expiresAt = (int) $expiresAtStr;

        if ($expiresAt < time()) {
            return null; // Expired
        }

        $secret = (string) config('messaging.hash_key', config('app.key'));
        $payload = "{$channel}|{$recipientHash}|{$expiresAt}";
        $expectedSig = hash_hmac('sha256', "unsubscribe:{$payload}", $secret);

        if (! hash_equals($expectedSig, $signature)) {
            return null; // Tampered
        }

        return [
            'channel' => $channel,
            'recipient_hash' => $recipientHash,
            'expires_at' => $expiresAt,
        ];
    }
}
