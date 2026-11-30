<?php

namespace App\Enums;

/**
 * The whitelisted orderings a product listing may take.
 *
 * This enum is the *only* path from `?sort=` to `orderBy()`. The request
 * validates the incoming string against `self::values()`; the Action resolves it
 * back to a case and asks it for its (column, direction) pair. A client value
 * is therefore never a column name — it can only ever pick one of these cases,
 * which is what makes `?sort=id;drop` a 422 rather than a syntax error or
 * worse.
 *
 * `relevance` is the odd one out: it has no column of its own because ordering
 * by match quality only makes sense when a search term exists. The Action falls
 * back to `newest` when `q` is absent, rather than answering 422 for a sort a
 * human might reasonably pick.
 */
enum ProductSort: string
{
    case Newest = 'newest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case Popular = 'popular';
    case BestRated = 'best_rated';
    case BiggestDiscount = 'biggest_discount';
    case Relevance = 'relevance';

    /**
     * The orderBy pairs this sort maps to, outermost first.
     *
     * `id` is always the last tiebreaker — two products that compare equal on
     * the real key must still paginate deterministically, or a page boundary
     * can repeat or skip a row.
     *
     * @return list<array{0: string, 1: 'asc'|'desc'}>
     */
    public function orderBy(): array
    {
        return match ($this) {
            self::Newest => [
                ['published_at', 'desc'],
                ['id', 'desc'],
            ],
            self::PriceAsc => [
                ['min_price_cents', 'asc'],
                ['id', 'asc'],
            ],
            self::PriceDesc => [
                ['min_price_cents', 'desc'],
                ['id', 'desc'],
            ],
            self::Popular => [
                ['sales_count', 'desc'],
                ['rating_count', 'desc'],
                ['id', 'desc'],
            ],
            self::BestRated => [
                ['rating_avg', 'desc'],
                ['rating_count', 'desc'],
                ['id', 'desc'],
            ],
            self::BiggestDiscount => [
                ['max_discount_percent', 'desc'],
                ['id', 'desc'],
            ],
            self::Relevance => [
                // Resolved by the caller from the search engine's score; never
                // reached when there is no `q` — see ListProducts.
                ['relevance_score', 'desc'],
                ['id', 'desc'],
            ],
        };
    }

    /**
     * The ordering a client gets when it asks for nothing.
     */
    public static function default(): self
    {
        return self::Newest;
    }

    /**
     * Every token a client may send, for the validation rule.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $sort): string => $sort->value, self::cases());
    }
}
