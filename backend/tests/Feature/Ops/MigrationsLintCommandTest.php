<?php

use App\Console\Commands\MigrationsLintCommand;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->lintFixturesDir = storage_path('framework/testing/migration_fixtures');
    File::ensureDirectoryExists($this->lintFixturesDir);
});

afterEach(function () {
    File::deleteDirectory($this->lintFixturesDir);
});

it('passes on all current repository migrations', function () {
    $this->artisan(MigrationsLintCommand::class)
        ->expectsOutputToContain('Migration Safety Lint')
        ->assertExitCode(0);
});

it('flags unannotated destructive operations in up method', function () {
    $badMigration = <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('legacy_token');
        });
    }
    public function down(): void {}
};
PHP;

    File::put($this->lintFixturesDir . '/2026_99_99_000000_bad_migration.php', $badMigration);

    $this->artisan(MigrationsLintCommand::class, ['--path' => $this->lintFixturesDir])
        ->assertExitCode(1);
});

it('accepts destructive operations with expand-contract annotation', function () {
    $annotatedMigration = <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('users', function (Blueprint $table) {
            // expand-contract: legacy_token was replaced in Phase 14 and is now completely unused
            $table->dropColumn('legacy_token');
        });
    }
    public function down(): void {}
};
PHP;

    File::put($this->lintFixturesDir . '/2026_99_99_000001_good_migration.php', $annotatedMigration);

    $this->artisan(MigrationsLintCommand::class, ['--path' => $this->lintFixturesDir])
        ->assertExitCode(0);
});
