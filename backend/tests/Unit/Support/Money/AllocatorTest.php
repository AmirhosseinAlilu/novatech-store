<?php

use App\Support\Money\Allocator;

/*
|--------------------------------------------------------------------------
| Allocator — the integer split that keeps discounts and taxes summing
| exactly to their totals. Plain PHPUnit: no application boot, because the
| algorithm is pure arithmetic.
|--------------------------------------------------------------------------
*/

it('splits evenly when weights allow', function () {
    expect(Allocator::allocate(300, [100, 100, 100]))->toBe([100, 100, 100]);
});

it('splits proportionally to weights', function () {
    // 300 across 100/200 → 100/200.
    expect(Allocator::allocate(300, [100, 200]))->toBe([100, 200]);
});

it('gives the remainder to the largest remainder', function () {
    // 100 across three equal weights: 33/33/34 — the unit goes to the
    // first index because the remainders tie and index order wins.
    expect(Allocator::allocate(100, [1, 1, 1]))->toBe([34, 33, 33]);
});

it('sums exactly to the total for awkward weights', function () {
    foreach ([
        [997, [3, 7, 11, 13]],
        [1, [1, 1, 1, 1, 1]],
        [10_000, [333, 667]],
        [7, [50, 50]],
    ] as [$total, $weights]) {
        $result = Allocator::allocate($total, $weights);
        expect(array_sum($result))->toBe($total);
        expect($result)->toHaveCount(count($weights));
    }
});

it('is deterministic — same input, same output', function () {
    $a = Allocator::allocate(101, [7, 7, 7]);
    $b = Allocator::allocate(101, [7, 7, 7]);
    expect($a)->toBe($b);
});

it('returns zeros when the total is zero', function () {
    expect(Allocator::allocate(0, [5, 5]))->toBe([0, 0]);
});

it('returns zeros when all weights are zero', function () {
    expect(Allocator::allocate(500, [0, 0]))->toBe([0, 0]);
});

it('handles a single weight', function () {
    expect(Allocator::allocate(42, [9]))->toBe([42]);
});

it('handles an empty weight set', function () {
    expect(Allocator::allocate(42, []))->toBe([]);
});

it('refuses a negative total', function () {
    Allocator::allocate(-1, [1]);
})->throws(InvalidArgumentException::class);

it('keeps every share non-negative', function () {
    $result = Allocator::allocate(3, [1, 1, 1, 1]);
    expect(array_sum($result))->toBe(3);
    foreach ($result as $share) {
        expect($share)->toBeGreaterThanOrEqual(0);
    }
});
