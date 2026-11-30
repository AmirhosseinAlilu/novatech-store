<?php

use Illuminate\Support\Facades\Http;

it('refuses to run when APP_ENV is production and MEILI_MASTER_KEY is in env file', function () {
    config(['app.env' => 'production']);
    putenv('MEILI_MASTER_KEY=master-key-placeholder-32-chars-long!');

    $this->artisan('search:provision', ['--check-env-leak' => true])
        ->assertFailed();
});

it('provisions search and admin keys via Meilisearch keys API', function () {
    config(['app.env' => 'testing']);
    putenv('MEILI_MASTER_KEY=master-key-placeholder-32-chars-long!');

    Http::fake([
        'http://127.0.0.1:7700/keys' => Http::sequence()
            ->push(['key' => 'search-key-generated-12345678901234567890'], 201)
            ->push(['key' => 'admin-key-generated-12345678901234567890'], 201),
    ]);

    $this->artisan('search:provision', ['--key' => 'master-key-placeholder-32-chars-long!'])
        ->expectsOutputToContain('Generated Search API Key')
        ->expectsOutputToContain('Generated Admin API Key')
        ->assertSuccessful();

    Http::assertSentCount(2);
});
