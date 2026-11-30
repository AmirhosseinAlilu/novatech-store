<?php

namespace App\Support\Text;

/**
 * Whether a text carries something link-shaped — URL, domain, email, or
 * phone number.
 *
 * Ordinary prose is safe: decimals like "4.5" are not domains,
 * and normal words do not trip the URL regex. The detector is
 * deliberately conservative — a false positive means a real review is
 * rejected, which is worse than a slightly-too-lenient spam check.
 */
final class LinkDetector
{
    /**
     * The host patterns: explicit schemes, www, or a bare domain.
     *
     * A bare domain is `word.tld` — a TLD from the whitelist is the
     * signal, so decimals like "4.5" or non-TLD dotted tokens never trip it,
     * while "shop.com" does.
     */
    private const TLD_PATTERN = '(?:com|net|org|io|ir|co|app|dev|shop|info|biz|me|xyz|online|site|store|tech|top|pro|vip|tk|ml|ga|cf|gq|ru|cn|in|uk|de|fr|jp|kr|au|ca|us|eu|it|es|nl|be|ch|se|no|fi|dk|pl|pt|gr|tr|ae|sa|qa|kw|iq|il|eg|za|ng|ke|br|mx|ar|cl|pe|ve|th|id|my|ph|vn|sg|hk|tw|pk|bd|lk|np|af)';

    /**
     * Whether the text carries a link.
     */
    public static function contains(string $text): bool
    {
        // Explicit scheme or protocol-relative — never legitimate prose.
        if (preg_match('/(?:https?|ftp):\/\/|\/\/(?:www\.)?[-a-zA-Z0-9@:%._+~#=]{1,256}\./i', $text) === 1) {
            return true;
        }

        // www.domain — a pasted link without a scheme.
        if (preg_match('/\bwww\.[-a-zA-Z0-9]+\./i', $text) === 1) {
            return true;
        }

        // Bare domain — word + dot + known TLD, bounded so ordinary prose words
        // ending in the TLD do not false-positive.
        if (preg_match('/\b(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+'.self::TLD_PATTERN.'(?:\b|\/|$)/i', $text) === 1) {
            return true;
        }

        // Email — anything@anything.
        if (preg_match('/\b\S+@\S+\.\S+\b/', $text) === 1) {
            return true;
        }

        // Phone numbers (North American, E.164 international, or 11-digit local) —
        // the spam vector is a phone number, not a short order or model ID.
        if (preg_match('/\b0(?:9\d{9}|[1-8]\d{9,10})\b/', $text) === 1) {
            return true;
        }

        if (preg_match('/(?:\+?1[-.\s]?)?(?:\(\d{3}\)|\b\d{3})[-.\s]\d{3}[-.\s]\d{4}\b/', $text) === 1) {
            return true;
        }

        if (preg_match('/\+\d{1,3}[-.\s]?\d{7,14}\b/', $text) === 1) {
            return true;
        }

        return false;
    }
}
