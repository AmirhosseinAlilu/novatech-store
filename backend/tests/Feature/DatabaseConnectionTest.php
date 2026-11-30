<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Phase 2 foundation test — the application really talks to MySQL 8, and the
| framework migrations run.
|
| RefreshDatabase is opt-in here and only here: it truncates and migrates
| shop_testing (see the guard in tests/TestCase.php).
|--------------------------------------------------------------------------
*/

uses(RefreshDatabase::class);

it('connects to the dedicated mysql testing schema', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('shop_testing');
});

it('answers a trivial query', function () {
    expect(DB::selectOne('select 1 as ok')->ok)->toBe(1);
});

it('runs the framework migrations', function () {
    expect(Schema::hasTable('users'))->toBeTrue()
        ->and(Schema::hasTable('cache'))->toBeTrue()
        ->and(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('personal_access_tokens'))->toBeTrue();
});

it('creates tables as innodb with the utf8mb4 charset', function () {
    $table = DB::selectOne(
        'select ENGINE, TABLE_COLLATION from information_schema.TABLES where TABLE_SCHEMA = ? and TABLE_NAME = ?',
        [DB::connection()->getDatabaseName(), 'users'],
    );

    expect($table)->not->toBeNull()
        ->and($table->ENGINE)->toBe('InnoDB')
        ->and($table->TABLE_COLLATION)->toStartWith('utf8mb4');
});
