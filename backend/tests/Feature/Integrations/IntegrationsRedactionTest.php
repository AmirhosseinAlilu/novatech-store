<?php

use App\Logging\LogRedactor;
use App\Services\Alerts\AlertNotifier;
use Illuminate\Support\Facades\Log;
use Monolog\Level;
use Monolog\LogRecord;

it('redacts shk_ api keys and whsec_ webhook secrets in log messages and context', function () {
    $redactor = new LogRedactor();

    $fakeKey = 'shk_live_a1b2c3d4e5f6g7h8_secretkey1234567890abcdefghijklmnopqrstuvw';
    $fakeSecret = 'whsec_99998888777766665555444433332222';

    // 1. Direct string redaction
    expect($redactor->redact("Calling with key {$fakeKey}"))->toBe('Calling with key [REDACTED]')
        ->and($redactor->redact("Webhook secret is {$fakeSecret}"))->toBe('Webhook secret is [REDACTED]');

    // 2. Context array redaction
    $context = [
        'api_client' => 'n8n',
        'key' => $fakeKey,
        'nested' => [
            'webhook_secret' => $fakeSecret,
            'other_data' => 'safe_value',
        ],
    ];

    $redactedContext = $redactor->redact($context);
    expect($redactedContext['key'])->toBe('[REDACTED]')
        ->and($redactedContext['nested']['webhook_secret'])->toBe('[REDACTED]')
        ->and($redactedContext['nested']['other_data'])->toBe('safe_value');

    // 3. Monolog record processing
    $record = new LogRecord(
        datetime: new DateTimeImmutable(),
        channel: 'shop',
        level: Level::Info,
        message: "Key exposed: {$fakeKey}",
        context: ['secret' => $fakeSecret],
        extra: ['token' => $fakeKey]
    );

    $processed = $redactor->processRecord($record);
    expect($processed->message)->toBe('Key exposed: [REDACTED]')
        ->and($processed->context['secret'])->toBe('[REDACTED]')
        ->and($processed->extra['token'])->toBe('[REDACTED]');
});

it('redacts shk_ and whsec_ secrets before dispatching alerts via AlertNotifier', function () {
    $notifier = new AlertNotifier();
    $fakeKey = 'shk_test_1234567890abcdef_secretkey1234567890abcdefghijklmnopqrstuvw';

    config(['shop.alerts.channel' => 'log']);

    Log::shouldReceive('channel')
        ->with('shop')
        ->andReturnSelf();

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(function ($message, $context) use ($fakeKey) {
            return ! str_contains($message, $fakeKey)
                && str_contains($message, '[REDACTED]');
        });

    $notifier->send('warning', 'Secret alert', "Leak happened: {$fakeKey}");
});
