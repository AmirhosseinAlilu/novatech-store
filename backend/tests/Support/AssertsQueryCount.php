<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;

trait AssertsQueryCount
{
    /**
     * Execute a callback and assert that the number of database queries executed
     * is less than or equal to $maxQueries.
     */
    public function assertQueryCountLessThanOrEqual(int $maxQueries, callable $callback): mixed
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $result = $callback();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $actualCount = count($queries);

        $message = sprintf(
            "Expected query count to be <= %d, but %d queries were executed.\nQueries:\n%s",
            $maxQueries,
            $actualCount,
            implode("\n", array_map(fn($q) => sprintf("[%d ms] %s (%s)", $q['time'], $q['query'], json_encode($q['bindings'])), $queries))
        );

        Assert::assertLessThanOrEqual($maxQueries, $actualCount, $message);

        return $result;
    }

    /**
     * Alias for assertQueryCountLessThanOrEqual.
     */
    public function assertQueryCount(int $maxQueries, callable $callback): mixed
    {
        return $this->assertQueryCountLessThanOrEqual($maxQueries, $callback);
    }
}
