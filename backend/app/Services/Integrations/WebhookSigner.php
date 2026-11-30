<?php

namespace App\Services\Integrations;

use Illuminate\Support\Str;

final class WebhookSigner
{
    public const TOLERANCE_SECONDS = 300;

    public static function generateSecret(): string
    {
        return 'whsec_' . Str::random(32);
    }

    /**
     * Compute the Stripe-style signature header.
     * Supports dual signature if previous secret is provided for grace period.
     */
    public static function sign(string $rawBody, int $timestamp, string $secret, ?string $previousSecret = null): string
    {
        $signedPayload = "{$timestamp}.{$rawBody}";
        $primarySignature = hash_hmac('sha256', $signedPayload, $secret);

        $header = "t={$timestamp},v1={$primarySignature}";

        if ($previousSecret !== null && $previousSecret !== '') {
            $graceSignature = hash_hmac('sha256', $signedPayload, $previousSecret);
            $header .= ",v1={$graceSignature}";
        }

        return $header;
    }

    /**
     * Verify an incoming signature header against a secret and raw payload.
     *
     * @return array{valid: bool, reason: ?string}
     */
    public static function verify(string $rawBody, string $header, string $secret, ?int $currentTime = null): array
    {
        $currentTime ??= time();

        $timestamp = null;
        $signatures = [];

        $items = explode(',', trim($header));
        foreach ($items as $item) {
            $parts = explode('=', trim($item), 2);
            if (count($parts) !== 2) {
                continue;
            }

            [$key, $value] = $parts;
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || empty($signatures)) {
            return ['valid' => false, 'reason' => 'Missing timestamp or signature in header.'];
        }

        // Check timestamp tolerance
        if (abs($currentTime - $timestamp) > self::TOLERANCE_SECONDS) {
            return ['valid' => false, 'reason' => 'Timestamp outside acceptable tolerance window (300s).'];
        }

        $expectedPayload = "{$timestamp}.{$rawBody}";
        $expectedSignature = hash_hmac('sha256', $expectedPayload, $secret);

        foreach ($signatures as $sig) {
            if (hash_equals($expectedSignature, $sig)) {
                return ['valid' => true, 'reason' => null];
            }
        }

        return ['valid' => false, 'reason' => 'Signature mismatch.'];
    }
}
