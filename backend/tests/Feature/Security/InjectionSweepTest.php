<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('safely handles SQL injection attempts in search queries without SQL errors', function (string $payload) {
    $response = $this->getJson('/api/v1/products?q='.urlencode($payload));

    $response->assertOk()
        ->assertJsonPath('success', true);
})->with([
    "' OR '1'='1",
    "'; DROP TABLE users; --",
    "') UNION SELECT null, null, null--",
    "admin' --",
    "1' AND SLEEP(1) AND '1'='1",
]);

it('safely handles array fuzzing on scalar search parameter', function () {
    $response = $this->getJson('/api/v1/products?q[fuzz]=hack');

    // Either handled gracefully as string/empty or rejected with 422 validation, never 500
    expect($response->status())->toBeIn([200, 422]);
});

it('rejects malicious sort parameters with validation error rather than interpolating into SQL', function () {
    $response = $this->getJson('/api/v1/products?sort=' . urlencode('created_at; DROP TABLE products;'));

    $response->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'sort');
});

it('safely handles unicode fuzzing, null bytes, and bidirectional overrides in search', function (string $payload) {
    $response = $this->getJson('/api/v1/products?q='.urlencode($payload));

    $response->assertOk()
        ->assertJsonPath('success', true);
})->with([
    "گوشی\u{200C}موبایل", // Persian ZWNJ
    "موبایل\u{202E}txt.exe", // BiDi override
    "تست\0nullbyte", // Null byte
    "🔥 emoji \u{1F525} test", // 4-byte UTF8 emoji
]);
