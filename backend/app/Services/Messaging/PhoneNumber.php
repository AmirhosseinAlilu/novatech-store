<?php

namespace App\Services\Messaging;

use App\Support\TextNormalizer;
use Stringable;

final class PhoneNumber implements Stringable
{
    private string $e164;

    private function __construct(string $e164)
    {
        $this->e164 = $e164;
    }

    /**
     * Parse and normalize international E.164 (+[1-9]\d{6,14}) or US 10/11-digit numbers.
     * Unprefixed 10-digit numbers default to +1 (US/NANP).
     */
    public static function parse(?string $raw): ?self
    {
        if ($raw === null) {
            return null;
        }

        $normalized = self::cleanAndFoldDigits($raw);
        if ($normalized === '') {
            return null;
        }

        // Standard E.164 format (+country + subscriber, 7..15 digits total)
        if (preg_match('/^\+([1-9]\d{6,14})$/', $normalized, $matches)) {
            return new self('+' . $matches[1]);
        }

        // International 00-prefixed format (e.g. 0015552345678 -> +15552345678)
        if (preg_match('/^00([1-9]\d{6,14})$/', $normalized, $matches)) {
            return new self('+' . $matches[1]);
        }

        // US 11-digit with country code 1 and valid NXX area code
        if (preg_match('/^1([2-9]\d{9})$/', $normalized, $matches)) {
            return new self('+1' . $matches[1]);
        }

        // US 10-digit local format (e.g. 5552345678, (555) 234-5678)
        if (preg_match('/^([2-9]\d{9})$/', $normalized, $matches)) {
            return new self('+1' . $matches[1]);
        }

        return null;
    }

    public static function isValid(?string $raw): bool
    {
        return self::parse($raw) !== null;
    }

    /**
     * Canonical E.164 representation, e.g. "+15552345678".
     */
    public function e164(): string
    {
        return $this->e164;
    }

    /**
     * Canonical stored phone format (compact E.164, fits verified_phone VARCHAR(16)).
     */
    public function national(): string
    {
        return $this->e164;
    }

    /**
     * Masked display format preserving leading prefix and last 4 digits, e.g. "+1555***5678".
     */
    public function masked(): string
    {
        $len = strlen($this->e164);
        if ($len <= 6) {
            return '***' . substr($this->e164, -2);
        }

        return substr($this->e164, 0, min(5, $len - 4)) . '***' . substr($this->e164, -4);
    }

    /**
     * Generate an HMAC-SHA256 hash for secure database lookup.
     */
    public function hash(string $secret): string
    {
        return hash_hmac('sha256', 'phone:' . $this->e164, $secret);
    }

    public function __toString(): string
    {
        return $this->e164;
    }

    private static function cleanAndFoldDigits(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        $cleaned = TextNormalizer::digitsToLatin($raw);

        return preg_replace('/[\s\-\(\)\._]/', '', $cleaned) ?? '';
    }
}
