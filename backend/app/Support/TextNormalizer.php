<?php

namespace App\Support;

/**
 * Canonicalise text and search queries so formatting variants match consistently.
 *
 * Folds Unicode/compatibility digits to ASCII, strips invisible zero-width
 * characters and combining marks, normalises multi-whitespace runs, lowercases
 * UTF-8 text cleanly, and provides SQL LIKE wildcard escaping.
 */
final class TextNormalizer
{
    /**
     * Variant letterforms & combining marks folded during normalization.
     *
     * @var array<string, string>
     */
    private const LETTER_FOLD = [
        'ي' => 'ی',
        'ك' => 'ک',
        'آ' => 'ا',
        'أ' => 'ا',
        'إ' => 'ا',
        'ؤ' => 'و',
        'ة' => 'ه',
        'ۀ' => 'ه',
        'ھ' => 'ه',
        'ە' => 'ه',
        'ې' => 'ی',
        'ى' => 'ی',
        'ئ' => 'ی',
        'ء' => '',
        'ً' => '',
        'ٌ' => '',
        'ٍ' => '',
        'َ' => '',
        'ُ' => '',
        'ِ' => '',
        'ّ' => '',
        'ْ' => '',
        'ٰ' => '',
        'ـ' => '',
    ];

    /**
     * Unicode decimal digits folded to ASCII Latin digits.
     *
     * @var array<string, string>
     */
    private const DIGIT_FOLD = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    private const ZWNJ = "\u{200C}";

    /**
     * Invisible control/formatting characters that break token matching.
     *
     * @var list<string>
     */
    private const INVISIBLE = [
        "\u{200B}",
        "\u{200D}",
        "\u{FEFF}",
        "\u{00AD}",
    ];

    /**
     * Fold Unicode decimal digits to ASCII Latin digits.
     */
    public static function digitsToLatin(string $text): string
    {
        return strtr($text, self::DIGIT_FOLD);
    }

    /**
     * Normalise a raw query string for indexed matching and deduplication.
     */
    public static function normalise(string $term): string
    {
        $term = strtr($term, self::LETTER_FOLD);
        $term = strtr($term, self::DIGIT_FOLD);
        $term = str_replace(self::INVISIBLE, '', $term);
        $term = str_replace(self::ZWNJ, ' ', $term);
        $term = mb_strtolower($term);
        $term = preg_replace('/\s+/u', ' ', $term) ?? $term;

        return trim($term);
    }

    /**
     * Alias for normalise().
     */
    public static function normalize(string $term): string
    {
        return self::normalise($term);
    }

    /**
     * Split a normalised term into non-empty search tokens.
     *
     * @return list<string>
     */
    public static function words(string $normalised): array
    {
        if ($normalised === '') {
            return [];
        }

        return array_values(array_filter(explode(' ', $normalised), fn (string $w): bool => $w !== ''));
    }

    /**
     * Escape SQL LIKE metacharacters so literal %, _, and \ match themselves.
     */
    public static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
