<?php

namespace App\Support\Text;

/**
 * The text a customer wrote — stripped to plain text.
 *
 * Stored as plain text only: tags are removed, control and zero-width
 * characters (except ZWNJ U+200C) are dropped, whitespace is
 * normalised, and Unicode yeh/kaf variants are folded cleanly. A stored review or
 * question is never HTML, so the frontend can render it as text and never
 * reach for dangerouslySetInnerHTML.
 */
final class UserTextSanitizer
{
    /**
     * Sanitise a string to plain text.
     */
    public static function clean(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        // Strip tags — a paste from a Word doc or a crafted `<img>` carries
        // markup that has no business inside a review.
        $text = strip_tags($text);

        // Drop control and zero-width chars, EXCEPT ZWNJ (U+200C) —
        // half-space joining is legitimate and removing it would alter
        // words. \x{200B} is ZWSP and \x{200D} is ZWJ — both stripped;
        // \x{200C} is ZWNJ and survives.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
        $text = preg_replace('/\x{200B}|\x{200D}|\x{FEFF}/u', '', $text) ?? '';

        // Fold Arabic yeh/kaf variants to canonical forms so mixed-keyboard
        // text searches and deduplicates consistently.
        $text = strtr($text, ['ي' => 'ی', 'ك' => 'ک']);

        // Normalise whitespace: line-endings to \n, tabs to space, 3+ spaces
        // to 2 (a double space is a typo, not a layout), trim.
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\t", ' ', $text);
        $text = preg_replace('/ {3,}/u', '  ', $text) ?? '';
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? '';

        return trim($text);
    }

    /**
     * The sha1 of the normalised text — the dedupe key a question's
     * `body_hash` uses so "the same question asked twice" is a unique
     * constraint regardless of whitespace or case.
     */
    public static function hash(string $text): string
    {
        $normalised = mb_strtolower(self::clean($text));

        return sha1($normalised);
    }
}
