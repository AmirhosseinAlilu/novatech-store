<?php

namespace App\Support\Seo;

/**
 * Normalizes currency and prices for Schema.org JSON-LD.
 *
 * Schema.org `priceCurrency` is `USD` (US Dollar).
 * The project stores and operates in integer USD cents (ADR-005),
 * and formats prices as decimal USD strings (e.g. "19.99") for Schema.org.
 */
final class CurrencyForSchema
{
    public const CURRENCY = 'USD';

    /**
     * Standard ISO 4217 currency code for US Dollar.
     */
    public static function currency(): string
    {
        return self::CURRENCY;
    }

    /**
     * Format a price stored in integer USD cents as a decimal USD string for schema output.
     */
    public static function format(int|float $cents): string
    {
        return number_format(((int) round($cents)) / 100, 2, '.', '');
    }

    /**
     * Convert a dollar amount to integer USD cents.
     */
    public static function dollarsToCents(int|float $dollars): int
    {
        return (int) round($dollars * 100);
    }
}
