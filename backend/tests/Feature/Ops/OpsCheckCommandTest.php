<?php

namespace Tests\Feature\Ops;

use App\Services\Alerts\AlertNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OpsCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_ops_check_command_succeeds_in_healthy_environment(): void
    {
        $this->artisan('ops:check')
            ->assertSuccessful()
            ->expectsOutputToContain('Shop Infrastructure Ops Check: HEALTHY');
    }

    public function test_ops_check_command_outputs_valid_json(): void
    {
        Artisan::call('ops:check', ['--json' => true]);
        $output = Artisan::output();
        $json = json_decode($output, true);

        $this->assertIsArray($json);
        $this->assertEquals('healthy', $json['status']);
        $this->assertArrayHasKey('database', $json['checks']);
        $this->assertEquals('ok', $json['checks']['database']['status']);
        $this->assertArrayHasKey('cache', $json['checks']);
        $this->assertEquals('ok', $json['checks']['cache']['status']);
    }

    public function test_ops_check_parses_backup_status_file(): void
    {
        $statusPath = storage_path('app/backup-status.json');
        file_put_contents($statusPath, json_encode([
            'timestamp' => now()->subHours(2)->toIso8601String(),
            'filename' => 'shop-db-test.sql.gz',
            'size_bytes' => 1024,
            'sha256' => 'dummy',
            'restore_verified' => true,
            'tables_count' => 35,
        ]));

        try {
            Artisan::call('ops:check', ['--json' => true]);
            $output = Artisan::output();
            $json = json_decode($output, true);

            $this->assertIsArray($json);
            $this->assertEquals('ok', $json['checks']['backup']['status']);
            $this->assertTrue($json['checks']['backup']['restore_verified']);
            $this->assertEquals(35, $json['checks']['backup']['tables_count']);
        } finally {
            if (file_exists($statusPath)) {
                unlink($statusPath);
            }
        }
    }

    public function test_alert_notifier_sends_log_channel(): void
    {
        config(['shop.alerts.channel' => 'log']);

        $notifier = new AlertNotifier();
        $result = $notifier->send('warning', 'High Load', 'CPU at 95%');

        $this->assertTrue($result);
    }

    public function test_alert_notifier_sends_webhook(): void
    {
        Http::fake([
            'https://webhook.example.com/alerts' => Http::response(['status' => 'received'], 200),
        ]);

        config([
            'shop.alerts.channel' => 'webhook',
            'shop.alerts.webhook_url' => 'https://webhook.example.com/alerts',
            'shop.alerts.throttle_minutes' => 0,
        ]);

        $notifier = new AlertNotifier();
        $result = $notifier->send('critical', 'Database Replication Lag', 'Lag exceeded 60s');

        $this->assertTrue($result);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://webhook.example.com/alerts'
                && $request['level'] === 'CRITICAL'
                && $request['title'] === 'Database Replication Lag';
        });
    }

    public function test_alert_notifier_throttles_identical_alerts(): void
    {
        Cache::flush();

        Http::fake([
            'https://webhook.example.com/alerts' => Http::response(['status' => 'received'], 200),
        ]);

        config([
            'shop.alerts.channel' => 'webhook',
            'shop.alerts.webhook_url' => 'https://webhook.example.com/alerts',
            'shop.alerts.throttle_minutes' => 15,
        ]);

        $notifier = new AlertNotifier();

        $first = $notifier->send('warning', 'Disk Space Warning', 'Free disk < 15%');
        $this->assertTrue($first);
        Http::assertSentCount(1);

        $second = $notifier->send('warning', 'Disk Space Warning', 'Free disk < 15%');
        $this->assertFalse($second);
        Http::assertSentCount(1);
    }
}
