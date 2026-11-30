<?php

use App\Services\Messaging\PhoneNumber;

it('normalizes valid US and international E.164 phone numbers consistently', function (string $input, string $expectedE164, string $expectedNational, string $expectedMasked) {
    $phone = PhoneNumber::parse($input);

    expect($phone)->not->toBeNull();
    expect($phone->e164())->toBe($expectedE164);
    expect($phone->national())->toBe($expectedNational);
    expect($phone->masked())->toBe($expectedMasked);
})->with([
    'E.164 US format' => ['+15552345678', '+15552345678', '+15552345678', '+1555***5678'],
    'US formatted with parens and dashes' => ['(555) 234-5678', '+15552345678', '+15552345678', '+1555***5678'],
    'US unprefixed 10 digits' => ['5552345678', '+15552345678', '+15552345678', '+1555***5678'],
    'US 11 digits with 1' => ['15552345678', '+15552345678', '+15552345678', '+1555***5678'],
    'with 00 international prefix' => ['0015552345678', '+15552345678', '+15552345678', '+1555***5678'],
    'UK E.164' => ['+447911123456', '+447911123456', '+447911123456', '+4479***3456'],
    'Germany E.164 with spaces' => ['+49 151 2345 6789', '+4915123456789', '+4915123456789', '+4915***6789'],
    'folded unicode digits' => ['+۱۵۵۵۲۳۴۵۶۷۸', '+15552345678', '+15552345678', '+1555***5678'],
]);

it('rejects malformed or out-of-range phone numbers', function (?string $input) {
    $phone = PhoneNumber::parse($input);

    expect($phone)->toBeNull();
})->with([
    'null' => [null],
    'empty string' => [''],
    'whitespace only' => ['   '],
    'too short' => ['12345'],
    'too long' => ['+1234567890123456'],
    'non-digit random string' => ['invalid_phone'],
    'leading zero unprefixed' => ['09121234567'],
    'US starting with 1 locally' => ['1555234'],
]);

it('generates consistent HMAC hashes using a secret', function () {
    $phone1 = PhoneNumber::parse('(555) 234-5678');
    $phone2 = PhoneNumber::parse('+15552345678');

    $secret = 'test-secret-key-32-bytes-long-string!';

    expect($phone1->hash($secret))->toBe($phone2->hash($secret));
    expect(strlen($phone1->hash($secret)))->toBe(64); // SHA-256 hex
});
