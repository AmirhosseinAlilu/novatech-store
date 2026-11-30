<?php

namespace Tests\Feature\Security;

use Database\Seeders\PerfDatasetSeeder;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

final class SecurityAuditTest extends TestCase
{
    public function test_security_audit_command_runs_green_with_zero_findings(): void
    {
        $this->artisan('security:audit')
            ->expectsOutputToContain('Security audit passed: 0 vulnerabilities')
            ->assertExitCode(0);
    }

    public function test_perf_dataset_seeder_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn() => 'production');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('strictly prohibited in production');

        $seeder = new PerfDatasetSeeder();
        $seeder->run();
    }

    public function test_assert_query_count_helper_enforces_budget(): void
    {
        // 1. Passes when query count is under budget
        $this->assertQueryCount(2, function () {
            \Illuminate\Support\Facades\DB::select('SELECT 1');
        });

        // 2. Fails when query count exceeds budget
        $failed = false;
        try {
            $this->assertQueryCount(1, function () {
                \Illuminate\Support\Facades\DB::select('SELECT 1');
                \Illuminate\Support\Facades\DB::select('SELECT 2');
            });
        } catch (AssertionFailedError $e) {
            $failed = true;
            $this->assertStringContainsString('Expected query count to be <= 1', $e->getMessage());
        }

        $this->assertTrue($failed, 'Expected assertQueryCount to fail when budget exceeded.');
    }
}
