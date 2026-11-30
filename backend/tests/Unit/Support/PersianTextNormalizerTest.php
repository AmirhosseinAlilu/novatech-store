<?php

use App\Support\PersianTextNormalizer;

test('it folds arabic yeh and kaf to persian', function () {
    expect(PersianTextNormalizer::normalise('گوشي'))->toBe('گوشی');
    expect(PersianTextNormalizer::normalise('کیف'))->toBe('کیف');
    expect(PersianTextNormalizer::normalise('كیف'))->toBe('کیف');
});

test('it folds extended digits to ascii', function () {
    expect(PersianTextNormalizer::normalise('۱۲۸'))->toBe('128');
    expect(PersianTextNormalizer::normalise('۱۲۸ گیگ'))->toBe('128 گیگ');
    expect(PersianTextNormalizer::normalise('١٢٨'))->toBe('128');
});

test('it strips diacritics and tatweel', function () {
    expect(PersianTextNormalizer::normalise('کِتاب'))->toBe('کتاب');
    expect(PersianTextNormalizer::normalise('کتابـ'))->toBe('کتاب');
});

test('it converts zwnj to a real space', function () {
    expect(PersianTextNormalizer::normalise('نیم‌فاصله'))->toBe('نیم فاصله');
    expect(PersianTextNormalizer::normalise('نیم فاصله'))->toBe('نیم فاصله');
});

test('it collapses whitespace and trims', function () {
    expect(PersianTextNormalizer::normalise('  گوشی   سامسونگ  '))->toBe('گوشی سامسونگ');
});

test('it is idempotent', function () {
    $term = PersianTextNormalizer::normalise('گوشي ١٢٨ كیف');
    expect(PersianTextNormalizer::normalise($term))->toBe($term);
});

test('it lowercases', function () {
    expect(PersianTextNormalizer::normalise('GOSHI'))->toBe('goshi');
});

test('it splits a normalised term into words', function () {
    expect(PersianTextNormalizer::words('گوشی سامسونگ'))->toBe(['گوشی', 'سامسونگ']);
    expect(PersianTextNormalizer::words(''))->toBe([]);
    expect(PersianTextNormalizer::words('   '))->toBe([]);
});

test('it escapes LIKE metacharacters', function () {
    expect(PersianTextNormalizer::escapeLike('50%'))->toBe('50\\%');
    expect(PersianTextNormalizer::escapeLike('a_b'))->toBe('a\\_b');
    expect(PersianTextNormalizer::escapeLike('back\\slash'))->toBe('back\\\\slash');
});
