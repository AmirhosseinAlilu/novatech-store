<?php

use App\Support\Text\LinkDetector;
use App\Support\Text\PublicName;
use App\Support\Text\UserTextSanitizer;

// —— PublicName ————————————————————————————————————————————————————

it('formats a two-part name as first + last initial', function () {
    $user = (object) ['name' => 'Alex Morgan'];
    expect(PublicName::for($user))->toBe('Alex M.');
});

it('returns a single-word name as-is', function () {
    $user = (object) ['name' => 'Alex'];
    expect(PublicName::for($user))->toBe('Alex');
});

it('falls back for an empty name', function () {
    $user = (object) ['name' => ''];
    expect(PublicName::for($user))->toBe('Customer');
});

// —— UserTextSanitizer ————————————————————————————————————————————

it('strips HTML tags', function () {
    expect(UserTextSanitizer::clean('hello <b>world</b>'))->toBe('hello world');
});

it('removes zero-width characters but keeps ZWNJ', function () {
    // mb_chr produces the actual unicode chars — a PHP double-quoted
    // string does not understand \x{200B} and would leave the literal
    // text rather than the invisible character.
    $zwsp = mb_chr(0x200B);
    $zwnj = mb_chr(0x200C);
    $text = "test{$zwsp}test{$zwnj}word";
    expect(UserTextSanitizer::clean($text))->toBe("testtest{$zwnj}word");
});

it('normalises whitespace', function () {
    expect(UserTextSanitizer::clean("hello\n\n\n\nworld  "))->toBe("hello\n\nworld");
});

it('folds Arabic yeh and kaf to Persian', function () {
    expect(UserTextSanitizer::clean('يك'))->toBe('یک');
});

it('produces a stable dedupe hash', function () {
    $a = UserTextSanitizer::hash('Is this product true to size?');
    $b = UserTextSanitizer::hash('Is this product true to size?');
    expect($a)->toBe($b);
});

// —— LinkDetector —————————————————————————————————————————————————

it('detects a bare domain', function () {
    expect(LinkDetector::contains('I bought this from shop.com yesterday'))->toBeTrue();
});

it('detects a full URL', function () {
    expect(LinkDetector::contains('https://example.com/x'))->toBeTrue();
});

it('detects a phone number', function () {
    expect(LinkDetector::contains('Please call +15552345678 for details'))->toBeTrue();
});

it('detects an email', function () {
    expect(LinkDetector::contains('email me at a@b.com'))->toBeTrue();
});

it('does not flag normal product prose', function () {
    expect(LinkDetector::contains('Great product and matches the photos completely'))->toBeFalse();
});

it('does not flag a decimal number', function () {
    expect(LinkDetector::contains('Rated 4.5 stars out of 5'))->toBeFalse();
});

it('does not flag a short number', function () {
    expect(LinkDetector::contains('Model number 1234 arrived safely'))->toBeFalse();
});
