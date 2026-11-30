<?php

namespace App\Support\Money;

/**
 * Distribute a total across a set of weights, deterministically.
 *
 * The "how do I split this discount or tax across these lines" problem: a
 * coupon's discount must sum exactly to the order's coupon total, and a tax
 * must too — a naive proportional share rounds the cents away and leaves a
 * remainder nobody owns.
 *
 * The algorithm is largest-remainder with a deterministic tie-break:
 *
 *   - each line gets its floor share of the total;
 *   - the leftover units go to the lines with the largest remainders;
 *   - ties break by index order, so two lines with identical remainders get
 *     the same answer every time, which is what makes a re-run deterministic.
 *
 * Everything is integer — weights are already in the unit of account
 * (price_cents, quantity, whatever the caller uses as the split basis) and
 * the result is an array of the same length, summing exactly to `$total` USD cents.
 */
final class Allocator
{
    /**
     * Split $total across $weights proportionally.
     *
     * @param  int  $total  the amount to distribute — never negative
     * @param  array<int, int|float>  $weights  per-line weights (e.g. line totals)
     * @return array<int, int>  per-line allocations, summing exactly to $total
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);

        if ($total < 0) {
            throw new \InvalidArgumentException('Total must not be negative.');
        }

        if ($sum <= 0) {
            // Nothing to distribute over — every line gets zero.
            return array_fill(0, count($weights), 0);
        }

        $allocations = [];
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $i => $weight) {
            $share = intdiv($total * (int) $weight, $sum);
            $allocations[$i] = $share;
            $remainders[$i] = ($total * (int) $weight) - ($share * $sum);
            $allocated += $share;
        }

        // Hand the leftover units to the lines with the largest remainders,
        // one unit each, deterministic by index so a re-run always wins the
        // same line.
        $left = $total - $allocated;
        arsort($remainders);

        foreach (array_keys($remainders) as $i) {
            if ($left <= 0) {
                break;
            }
            $allocations[$i]++;
            $left--;
        }

        return array_values($allocations);
    }
}
