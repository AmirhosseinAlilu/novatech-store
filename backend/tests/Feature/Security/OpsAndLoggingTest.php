<?php

use App\Logging\LogRedactor;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Monolog\Level;
use Monolog\LogRecord;

uses(RefreshDatabase::class);

it('redacts sensitive credentials, tokens, and payment data from log payloads', function () {
    $redactor = new LogRedactor();

    $unredactedContext = [
        'email' => 'user@example.com',
        'password' => 'SuperSecret123!',
        'password_confirmation' => 'SuperSecret123!',
        'auth_token' => 'plain_text_bearer_token',
        'stripe_secret' => 'sk_live_12345',
        'card_number' => '5022-2910-1234-5678',
        'cvv2' => '123',
        'safe_data' => [
            'item_id' => 42,
            'api_key' => 'nested_secret_key',
        ],
    ];

    $record = new LogRecord(
        datetime: new DateTimeImmutable(),
        channel: 'security',
        level: Level::Info,
        message: 'User authentication event',
        context: $unredactedContext,
    );

    $processed = $redactor->processRecord($record);
    $ctx = $processed->context;

    expect($ctx['email'])->toBe('user@example.com')
        ->and($ctx['password'])->toBe('[REDACTED]')
        ->and($ctx['password_confirmation'])->toBe('[REDACTED]')
        ->and($ctx['auth_token'])->toBe('[REDACTED]')
        ->and($ctx['stripe_secret'])->toBe('[REDACTED]')
        ->and($ctx['card_number'])->toBe('[REDACTED]')
        ->and($ctx['cvv2'])->toBe('[REDACTED]')
        ->and($ctx['safe_data']['item_id'])->toBe(42)
        ->and($ctx['safe_data']['api_key'])->toBe('[REDACTED]');
});

it('serves the public health endpoint with ok status', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'ok');
});

it('guards the admin health diagnostics endpoint behind auth and permission', function () {
    // Guest gets 401
    $this->getJson('/api/v1/admin/health')->assertUnauthorized();

    // Customer gets 403
    $customer = User::factory()->create();
    $this->actingAs($customer)->getJson('/api/v1/admin/health')->assertForbidden();

    // Admin with permission gets 200 with complete diagnostics
    $admin = $this->signInAsAdmin([], ['dashboard.view']);
    $response = $this->actingAs($admin)->getJson('/api/v1/admin/health');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'healthy')
        ->assertJsonStructure([
            'success',
            'data' => [
                'status',
                'services' => [
                    'database' => ['status', 'latency_ms', 'connection'],
                    'cache' => ['status', 'latency_ms', 'store'],
                    'storage' => ['status', 'driver'],
                ],
                'system' => [
                    'php_version',
                    'laravel_version',
                    'app_environment',
                    'debug_mode',
                    'memory_usage_mb',
                    'memory_peak_mb',
                    'server_time',
                ],
            ],
        ]);
});

it('registers required scheduled pruning jobs in the console kernel', function () {
    $schedule = app()->make(Schedule::class);
    $events = collect($schedule->events());

    $commands = $events->map(fn ($event) => $event->command)->filter()->all();

    $joined = implode(' ', $commands);

    expect($joined)->toContain('storage:prune-orphans')
        ->and($joined)->toContain('sanctum:prune-expired')
        ->and($joined)->toContain('model:prune');
});
