<?php

use App\Support\TextNormalizer;

test('it folds variant digits and compatibility numerals to ASCII', function () {
    expect(TextNormalizer::normalise('۱۲۸ GB'))->toBe('128 gb');
    expect(TextNormalizer::normalise('١٢٨ GB'))->toBe('128 gb');
});

test('it strips zero-width non-joiner and collapses whitespace', function () {
    expect(TextNormalizer::normalise("Ultra\u{200C}Book   Pro"))->toBe('ultra book pro');
});

test('it lowercases English terms and trims whitespace', function () {
    expect(TextNormalizer::normalise('  Apple   MacBook Pro  '))->toBe('apple macbook pro');
});

test('it splits normalized queries into tokens', function () {
    expect(TextNormalizer::words(TextNormalizer::normalise('  Sony   WH1000XM5 ')))->toBe(['sony', 'wh1000xm5'])
        ->and(TextNormalizer::words(''))->toBe([]);
});

test('it escapes SQL LIKE wildcard metacharacters', function () {
    expect(TextNormalizer::escapeLike('50%'))->toBe('50\\%')
        ->and(TextNormalizer::escapeLike('a_b'))->toBe('a\\_b')
        ->and(TextNormalizer::escapeLike('back\\slash'))->toBe('back\\\\slash');
});
