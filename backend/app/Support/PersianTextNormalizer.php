<?php

namespace App\Support;

/**
 * Compatibility bridge forwarding legacy callers to {@see TextNormalizer}.
 *
 * @deprecated Use {@see TextNormalizer} directly.
 */
final class PersianTextNormalizer
{
    public static function digitsToLatin(string $text): string
    {
        return TextNormalizer::digitsToLatin($text);
    }

    public static function normalise(string $term): string
    {
        return TextNormalizer::normalise($term);
    }

    public static function normalize(string $term): string
    {
        return TextNormalizer::normalize($term);
    }

    /**
     * @return list<string>
     */
    public static function words(string $normalised): array
    {
        return TextNormalizer::words($normalised);
    }

    public static function escapeLike(string $value): string
    {
        return TextNormalizer::escapeLike($value);
    }
}
