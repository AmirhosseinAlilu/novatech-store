<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

App\Models\User::query()->get(['email','role'])->each(function ($u) {
    echo $u->email, ' ', $u->role->value, PHP_EOL;
});
