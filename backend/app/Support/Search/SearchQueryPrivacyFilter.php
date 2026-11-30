<?php

namespace App\Support\Search;

use App\Support\TextNormalizer;

final class SearchQueryPrivacyFilter
{
    /**
     * Determine if a raw or normalized search query is safe to log.
     * Prevents recording personal identifiers, contact details, payment info,
     * or abusive payloads into persistent search analytics.
     */
    public static function shouldLog(string $query): bool
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return false;
        }

        // Length limit (> 60 characters)
        if (mb_strlen($trimmed) > 60) {
            return false;
        }

        // Word count limit (> 8 words)
        $words = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($words) && count($words) > 8) {
            return false;
        }

        // Email address
        if (str_contains($trimmed, '@')) {
            return false;
        }

        // Fold Unicode digits to ASCII Latin digits for consistent regex evaluation
        $latinDigitsQuery = TextNormalizer::digitsToLatin($trimmed);

        // >= 8 consecutive digits (phone number, national ID, postal code, etc.)
        if (preg_match('/\d{8,}/', $latinDigitsQuery)) {
            return false;
        }

        // Bank card pattern (16 digits or 4 groups of 4 digits)
        if (preg_match('/\b\d{4}[-\s]?\d{4}[-\s]?\d{4}[-\s]?\d{4}\b/', $latinDigitsQuery)) {
            return false;
        }

        // IBAN pattern (e.g. IR followed by check digits or standard international IBAN)
        if (preg_match('/(?:IR\s*\d{2}|\b[A-Z]{2}\d{2}[A-Z0-9]{10,30}\b)/i', $latinDigitsQuery)) {
            return false;
        }

        return true;
    }
}
