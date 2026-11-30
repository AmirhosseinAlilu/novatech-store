<?php

namespace App\Console\Commands;

use App\Services\Catalog\ProductAggregateService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use PDO;
use Throwable;

final class E2EResetCommand extends Command
{
    protected $signature = 'e2e:reset';

    protected $description = 'Safely reset and re-seed the dedicated E2E test database';

    public function __construct()
    {
        parent::__construct();
        if (app()->isProduction()) {
            $this->setHidden(true);
        }
    }

    public function handle(): int
    {
        // 1. Production check
        if (app()->isProduction()) {
            $this->error('Refusing to run e2e:reset in production environment.');
            return self::FAILURE;
        }

        // 2. Strict APP_ENV check
        $appEnv = (string) config('app.env');
        if ($appEnv !== 'e2e') {
            $this->error("Refusing: e2e:reset is only permitted when APP_ENV=e2e (current: '{$appEnv}').");
            return self::FAILURE;
        }

        // 3. Strict database name check
        $connection = config('database.default', 'mysql');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'mysql' || ! preg_match('/_e2e$/', $database)) {
            $this->error("Refusing: database '{$database}' does not match /_e2e$/ to protect development and test data.");
            return self::FAILURE;
        }

        // 4. Identifier validation (alphanumeric and underscores only)
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $database)) {
            $this->error("Invalid database name identifier: '{$database}'");
            return self::FAILURE;
        }

        $host = (string) config("database.connections.{$connection}.host", '127.0.0.1');
        $port = (string) config("database.connections.{$connection}.port", '3306');
        $username = (string) config("database.connections.{$connection}.username", 'root');
        $password = (string) config("database.connections.{$connection}.password", '');

        // 5. Create database if missing via raw PDO
        try {
            $pdo = new PDO("mysql:host={$host};port={$port}", $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (Throwable $e) {
            $this->error("Failed to connect or create database '{$database}': " . $e->getMessage());
            return self::FAILURE;
        }

        $this->info("Resetting and migrating E2E database '{$database}'...");

        // 6. Run migrate:fresh with E2ESeeder
        $exitCode = Artisan::call('migrate:fresh', [
            '--seed' => true,
            '--seeder' => 'Database\\Seeders\\E2ESeeder',
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            $this->error('Failed to reset and seed E2E database: ' . Artisan::output());
            return self::FAILURE;
        }

        // 7. Clear caches
        Artisan::call('cache:clear');

        // 8. Refresh aggregates
        try {
            app(ProductAggregateService::class)->refreshAll();
        } catch (Throwable $e) {
            $this->warn('Product aggregates refresh notice: ' . $e->getMessage());
        }

        $this->info("E2E database '{$database}' successfully reset and seeded with deterministic test fixtures.");
        return self::SUCCESS;
    }
}
