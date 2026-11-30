<?php

use App\Console\Commands\ExpireUnpaidOrders;
use App\Console\Commands\OpsCheckCommand;
use App\Console\Commands\PruneCarts;
use App\Console\Commands\PruneOrphanStorageCommand;
use App\Console\Commands\ReconcilePaymentsCommand;
use Illuminate\Support\Facades\Schedule;

Schedule::command(PruneCarts::class)->daily();
Schedule::command(ExpireUnpaidOrders::class)->everyMinute()->withoutOverlapping();
Schedule::command(ReconcilePaymentsCommand::class)->everyFiveMinutes()->withoutOverlapping();
Schedule::command('ops:check --notify')->hourly();
Schedule::command(PruneOrphanStorageCommand::class)->daily();
Schedule::command('webhooks:dispatch-due')->everyMinute()->withoutOverlapping();
Schedule::command('webhooks:prune')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune')->daily();
Schedule::command('messages:abandoned-cart')->hourly()->withoutOverlapping();
Schedule::command('messaging:prune')->daily();
