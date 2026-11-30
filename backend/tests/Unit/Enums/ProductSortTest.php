<?php

use App\Enums\ProductSort;

test('every case has a non-empty orderBy with id as the last tiebreaker', function () {
    foreach (ProductSort::cases() as $sort) {
        $orderBy = $sort->orderBy();
        expect($orderBy)->not->toBeEmpty();
        expect($orderBy[array_key_last($orderBy)][0])->toBe('id');
    }
});

test('default is newest', function () {
    expect(ProductSort::default())->toBe(ProductSort::Newest);
});

test('values lists every case value', function () {
    expect(ProductSort::values())->toContain('newest', 'price_asc', 'price_desc', 'popular', 'best_rated', 'biggest_discount', 'relevance');
});

test('relevance maps to a score ordering', function () {
    expect(ProductSort::Relevance->orderBy()[0][0])->toBe('relevance_score');
});

test('tryFrom resolves a string to its case', function () {
    expect(ProductSort::tryFrom('price_asc'))->toBe(ProductSort::PriceAsc);
    expect(ProductSort::tryFrom('bogus'))->toBeNull();
});
