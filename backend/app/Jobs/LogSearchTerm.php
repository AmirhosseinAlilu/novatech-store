<?php

namespace App\Jobs;

use App\Support\CacheVersion;
use App\Support\Search\SearchQueryPrivacyFilter;
use App\Support\TextNormalizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Remember that someone searched for something.
 *
 * Two writes, both atomic upserts on the normalized term:
 *
 *   search_terms       the storewide popularity list /search/popular serves.
 *                      term is set once — the first spelling seen wins — while
 *                      searches_count and last_searched_at keep counting.
 *   search_histories   the per-user list /search/history serves, written only
 *                      when the request carried a signed-in user.
 *
 * Nothing but the term and the counters is ever written: no IP, no user agent,
 * no session id. The job is queued from the listing controller only for page
 * one with a term of at least two characters — a faceted reload with the same
 * `q` does not re-count, and a one-character query is refused by validation
 * upstream anyway.
 *
 * The job bumps the `search` cache version so /search/popular cannot serve a
 * stale list past the counter's TTL.
 */
final class LogSearchTerm implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public int $timeout = 30;

    /**
     * @param  string  $term  the raw query text, already validated 2–100 chars
     * @param  int|null  $userId  null for a guest; guests have no history
     * @param  int|null  $resultsCount  total products found for this search
     */
    public function __construct(
        private readonly string $term,
        private readonly ?int $userId = null,
        private readonly ?int $resultsCount = null,
    ) {}

    public function handle(): void
    {
        if (! SearchQueryPrivacyFilter::shouldLog($this->term)) {
            return;
        }

        $normalised = TextNormalizer::normalise($this->term);

        if ($normalised === '') {
            return;
        }

        $now = now();
        $isZero = $this->resultsCount === 0;

        // Atomic upsert: one statement either inserts the row or bumps its
        // counters, so two concurrent searches for the same term cannot race
        // into a duplicate or a lost increment.
        DB::table('search_terms')->upsert(
            [[
                'normalized_term' => $normalised,
                'term' => mb_substr($this->term, 0, 255),
                'searches_count' => 1,
                'zero_results_count' => $isZero ? 1 : 0,
                'last_results_count' => $this->resultsCount,
                'last_searched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['normalized_term'],
            [
                'searches_count' => DB::raw('searches_count + 1'),
                'zero_results_count' => $isZero ? DB::raw('zero_results_count + 1') : DB::raw('zero_results_count'),
                'last_results_count' => $this->resultsCount,
                'last_searched_at' => $now,
                'updated_at' => $now,
            ],
        );

        // Daily aggregate by configured display timezone calendar date
        $displayTimezone = (string) config('app.display_timezone', 'UTC');
        $displayDate = $now->copy()->setTimezone($displayTimezone)->toDateString();
        DB::table('search_term_daily')->upsert(
            [[
                'date' => $displayDate,
                'normalized_term' => $normalised,
                'searches_count' => 1,
                'zero_results_count' => $isZero ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['date', 'normalized_term'],
            [
                'searches_count' => DB::raw('searches_count + 1'),
                'zero_results_count' => $isZero ? DB::raw('zero_results_count + 1') : DB::raw('zero_results_count'),
                'updated_at' => $now,
            ],
        );

        if ($this->userId !== null) {
            DB::table('search_histories')->upsert(
                [[
                    'user_id' => $this->userId,
                    'normalized_term' => $normalised,
                    'term' => mb_substr($this->term, 0, 255),
                    'search_count' => 1,
                    'last_searched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['user_id', 'normalized_term'],
                [
                    'search_count' => DB::raw('search_count + 1'),
                    'last_searched_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        CacheVersion::bump('search');
    }
}
