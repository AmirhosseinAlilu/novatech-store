<?php

use Illuminate\Support\Facades\App;

it('refuses execution of perf:bench in production environment', function () {
    App::detectEnvironment(fn () => 'production');

    $this->artisan('perf:bench')
        ->expectsOutputToContain('cannot be executed in production')
        ->assertFailed();
});

it('executes perf:bench scenario in testing environment', function () {
    $this->artisan('perf:bench', ['--requests' => 5, '--no-fail' => true])
        ->expectsOutputToContain('Starting Phase 14 Performance Benchmark Suite')
        ->assertSuccessful();
});
