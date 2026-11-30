<?php

use App\Console\Commands\OpsExtensionsCommand;

it('verifies all required php extensions and imagewebp are available', function () {
    $this->artisan(OpsExtensionsCommand::class)
        ->expectsOutputToContain('Required PHP Extensions')
        ->assertExitCode(0);
});
